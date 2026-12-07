<?php

namespace Tests\Feature;

use App\Events\PaymentStatusChanged;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ShippingCharge;
use App\Models\User;
use Cart;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Regressions covered here:
 *
 *  1. /admin/order/all?keyword=<phone> returned nothing because the
 *     DataTables endpoint read ?keyword= as an order_status id whenever
 *     ?status= was empty (order_status = 1710000002 for the example phone).
 *  2. The admin order edit and invoice screens had no way to complete a
 *     payment: the invoice only printed the method, and the edit summary was
 *     read-only.
 *  3. Saving the order form reset the payment row to COD/pending, so a
 *     completed payment was reopened by the next order edit.
 *
 * This class borrows the real database, like the other order tests, and rolls
 * every write back with DatabaseTransactions.
 */
class AdminOrderPaymentSearchTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        $admin = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->first()
            ?? User::query()->first();

        $this->assertNotNull($admin, 'No admin user to authenticate as.');

        return $admin;
    }

    private function orderWithPayment(): Order
    {
        $order = Order::query()
            ->whereHas('orderdetails.image')
            ->whereHas('shipping')
            ->whereHas('payment')
            ->orderBy('id')
            ->first();

        $this->assertNotNull($order, 'The database needs one order with payment, shipping and an order detail.');

        return $order;
    }

    public function test_phone_keyword_search_returns_matching_order(): void
    {
        $order = $this->orderWithPayment();
        $phone = '019' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);

        DB::table('shippings')->where('order_id', $order->id)->update(['phone' => $phone]);

        $response = $this->actingAs($this->admin())
            ->getJson('/admin/order/all/datatable?draw=1&start=0&length=20&keyword=' . $phone);

        $response->assertOk();
        $payload = $response->json();

        $this->assertSame(1, $payload['recordsFiltered'], 'The phone keyword must narrow the grid to the matching order.');
        $this->assertNotEmpty($payload['data'], 'The matching order must be rendered as a row.');

        // The same order must also be found by invoice id through the same box.
        $byInvoice = $this->actingAs($this->admin())
            ->getJson('/admin/order/all/datatable?draw=1&start=0&length=20&keyword=' . $order->invoice_id);
        $byInvoice->assertOk();
        $this->assertGreaterThanOrEqual(1, $byInvoice->json('recordsFiltered'));
    }

    public function test_phone_search_matches_international_prefix(): void
    {
        $order = $this->orderWithPayment();
        $local = '019' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $national = substr($local, 1);

        // Stored without a plus, then with it. Both are the same number the
        // admin types locally, and both must be found.
        foreach (['88' . $national, '+88' . $national] as $stored) {
            DB::table('shippings')->where('order_id', $order->id)->update(['phone' => $stored]);

            $response = $this->actingAs($this->admin())
                ->getJson('/admin/order/all/datatable?draw=1&start=0&length=20&keyword=' . $local);

            $response->assertOk();
            $this->assertGreaterThanOrEqual(
                1,
                $response->json('recordsFiltered'),
                'A phone stored as ' . $stored . ' must match the local ' . $local . ' query.'
            );
        }
    }

    public function test_edit_page_shows_payment_completion_form(): void
    {
        $order = $this->orderWithPayment();

        $response = $this->actingAs($this->admin())
            ->get(route('admin.order.edit', ['invoice_id' => $order->invoice_id]));

        $response->assertOk();
        $this->assertPaymentForm($response->getContent(), $order);
    }

    public function test_invoice_page_shows_payment_completion_form(): void
    {
        $order = $this->orderWithPayment();

        $response = $this->actingAs($this->admin())
            ->get(route('admin.order.invoice', ['invoice_id' => $order->invoice_id]));

        $response->assertOk();
        $this->assertPaymentForm($response->getContent(), $order);
        $this->assertStringContainsString('Payment Status:', $response->getContent());
    }

    public function test_payment_form_marks_payment_paid(): void
    {
        Event::fake([PaymentStatusChanged::class]);

        $order = $this->orderWithPayment();
        Payment::query()->where('order_id', $order->id)->update(['payment_status' => 'pending']);

        $response = $this->actingAs($this->admin())
            ->post(route('admin.order.payment.update', ['invoice_id' => $order->invoice_id]), [
                'payment_status' => 'paid',
                'payment_method' => 'bkash',
                'amount' => 1234.50,
                'trx_id' => 'TESTTRX12345',
                'sender_number' => '01811112222',
            ]);

        $response->assertRedirect();

        $payment = Payment::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame('paid', $payment->payment_status);
        $this->assertSame('bkash', $payment->payment_method);
        $this->assertSame('TESTTRX12345', $payment->trx_id);
        $this->assertSame('01811112222', $payment->sender_number);
        $this->assertSame('1234.50', number_format((float) $payment->amount, 2, '.', ''));

        Event::assertDispatched(PaymentStatusChanged::class, function (PaymentStatusChanged $event) use ($order) {
            return $event->order->id === $order->id && $event->to === 'paid';
        });
    }

    public function test_order_update_does_not_reset_paid_payment(): void
    {
        $order = $this->orderWithPayment();
        $charge = ShippingCharge::query()->where('status', 1)->first();
        $detail = $order->orderdetails()->with('image')->first();
        $shipping = $order->shipping;

        $this->assertNotNull($charge, 'A shipping charge is required for the order edit form.');
        $this->assertNotNull($detail, 'The order needs a detail row for the POS cart.');
        $this->assertNotNull($shipping, 'The order needs its shipping row.');

        Payment::query()->where('order_id', $order->id)->update([
            'payment_method' => 'bkash',
            'payment_status' => 'paid',
            'trx_id' => 'KEEPME123',
        ]);

        Cart::instance('pos_shopping')->destroy();
        Cart::instance('pos_shopping')->add([
            'id' => $detail->product_id,
            'name' => $detail->product_name ?? 'Test product',
            'qty' => max(1, (int) $detail->qty),
            'price' => (float) ($detail->sale_price ?? 100),
            'options' => [
                'image' => '',
                'purchase_price' => (float) ($detail->purchase_price ?? 0),
                'product_discount' => (float) ($detail->product_discount ?? 0),
                'details_id' => $detail->id,
            ],
        ]);

        $response = $this->actingAs($this->admin())
            ->post(route('admin.order.update'), [
                'order_id' => $order->id,
                'name' => $shipping->name ?: 'Test Customer',
                'phone' => $shipping->phone ?: '01710000002',
                'address' => $shipping->address ?: 'Test address',
                'area' => $charge->id,
                'order_status' => (int) $order->order_status,
            ]);

        $response->assertRedirect(route('admin.order.edit', ['invoice_id' => $order->invoice_id]));

        $payment = Payment::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame('paid', $payment->payment_status, 'An order save must not reopen a paid payment.');
        $this->assertSame('bkash', $payment->payment_method);
        $this->assertSame('KEEPME123', $payment->trx_id);
    }

    private function assertPaymentForm(string $html, Order $order): void
    {
        $action = route('admin.order.payment.update', ['invoice_id' => $order->invoice_id]);

        foreach (['payment_status', 'payment_method', 'amount', 'trx_id', 'sender_number'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $html, 'Missing payment form field: ' . $field);
        }

        $this->assertStringContainsString('action="' . $action . '"', $html, 'The payment form must post to the payment endpoint.');
    }
}
