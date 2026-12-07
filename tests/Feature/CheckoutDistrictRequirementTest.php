<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Customer;
use App\Services\CourierFraudService;
use App\Services\FacebookTrackingService;
use App\Services\Ga4TrackingService;
use App\Services\TikTokTrackingService;
use Cart;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/**
 * Checkout geography.
 *
 * The customer no longer picks a district: the address is what the courier
 * delivers to, so the order derives its district from that address. Two
 * promises are pinned here:
 *
 *  1. Neither the classic nor the modern checkout renders a district select.
 *  2. order-save accepts a submission without district_id, places the order,
 *     and stores the district matched from the address text.
 *
 * Marker: CHECKOUT_DISTRICT_FROM_ADDRESS_OK
 */
class CheckoutDistrictRequirementTest extends TestCase
{
    use GrantsVariantStock;
    use SeedsCampaignCartLines;

    protected array $createdProductIds = [];

    protected array $createdOrderIds = [];

    protected array $createdCustomerIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(VerifyCsrfToken::class);
        Cart::instance('shopping')->destroy();
    }

    protected function tearDown(): void
    {
        Cart::instance('shopping')->destroy();

        if (! empty($this->createdOrderIds)) {
            foreach ($this->createdOrderIds as $orderId) {
                DB::table('notifications')
                    ->where('data', 'like', '%"order_id":'.(int) $orderId.'%')
                    ->delete();

                DB::table('inventory_reservations')->where('order_id', $orderId)->delete();
                DB::table('order_details')->where('order_id', $orderId)->delete();
                DB::table('payments')->where('order_id', $orderId)->delete();
                DB::table('shippings')->where('order_id', $orderId)->delete();
                DB::table('orders')->where('id', $orderId)->delete();
            }
        }

        if (! empty($this->createdCustomerIds)) {
            DB::table('customers')->whereIn('id', $this->createdCustomerIds)->delete();
        }

        if (! empty($this->createdProductIds)) {
            $variantIds = DB::table('product_variants')
                ->whereIn('product_id', $this->createdProductIds)
                ->pluck('id')
                ->all();

            if (! empty($variantIds)) {
                DB::table('variant_stocks')->whereIn('variant_id', $variantIds)->delete();
                DB::table('inventory_movements')->whereIn('variant_id', $variantIds)->delete();
                DB::table('inventory_reservations')->whereIn('variant_id', $variantIds)->delete();
            }

            DB::table('productimages')->whereIn('product_id', $this->createdProductIds)->delete();
            DB::table('product_variants')->whereIn('product_id', $this->createdProductIds)->delete();
            DB::table('products')->whereIn('id', $this->createdProductIds)->delete();
        }

        Mockery::close();

        parent::tearDown();
    }

    public function test_checkout_page_has_no_district_select(): void
    {
        $product = $this->createProduct();
        $this->seedNormalCartLine($product);

        $response = $this->get('/customer/checkout');

        $response->assertOk();
        $response->assertDontSee('name="district_id"', false);
        $response->assertDontSee('District / Area', false);

        fwrite(STDOUT, PHP_EOL.'CHECKOUT_DISTRICT_REMOVED_OK'.PHP_EOL);
    }

    public function test_modern_checkout_view_has_no_district_select(): void
    {
        $source = (string) file_get_contents(
            resource_path('views/frontend/fm/pages/customer/checkout.blade.php')
        );

        $this->assertStringNotContainsString('name="district_id"', $source, 'The modern checkout still asks for a district.');
        $this->assertStringNotContainsString('District / Area', $source, 'The modern checkout still shows the district label.');

        fwrite(STDOUT, PHP_EOL.'MODERN_CHECKOUT_DISTRICT_REMOVED_OK'.PHP_EOL);
    }

    public function test_order_save_without_district_resolves_it_from_the_address(): void
    {
        $product = $this->createProduct();
        $this->seedNormalCartLine($product);

        $shippingChargeId = (int) DB::table('shipping_charges')->value('id');
        $this->assertGreaterThan(0, $shippingChargeId, 'No shipping_charges row exists for the checkout fixture.');

        $customerId = DB::table('customers')->insertGetId([
            'name' => 'Address District Buyer',
            'slug' => 'address-district-buyer-'.Str::random(6),
            'phone' => '019'.random_int(10000000, 99999999),
            'email' => 'address_district_'.Str::random(6).'@example.test',
            'password' => bcrypt('secret123'),
            'verify' => 1,
            'image' => 'public/uploads/default/user.png',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $customer = Customer::findOrFail($customerId);
        $this->createdCustomerIds[] = $customerId;
        $this->be($customer, 'customer');

        $this->mockNonBlockingServices();

        $response = $this->post('/customer/order-save', [
            'name' => $customer->name,
            'phone' => $customer->phone,
            'address' => 'House 12, Road 5, Barishal',
            'area' => $shippingChargeId,
            'payment_method' => 'Cash On Delivery',
            // district_id deliberately omitted: the address supplies it.
        ]);

        $response->assertRedirectContains('/customer/order-success/');

        $location = (string) $response->headers->get('Location');
        $orderId = (int) substr($location, strrpos($location, '/') + 1);
        $this->assertGreaterThan(0, $orderId, 'The success redirect carries no order id.');
        $this->createdOrderIds[] = $orderId;

        $shipping = DB::table('shippings')->where('order_id', $orderId)->first();
        $this->assertNotNull($shipping, 'The order must have a shippings row.');
        $this->assertNotNull($shipping->district_id, 'The district must be resolved from the address.');

        // The districts table spells it "Barisal"; the address says "Barishal".
        // The resolver maps the customer spelling onto that row.
        $districtName = (string) DB::table('districts')->where('id', $shipping->district_id)->value('district');
        $this->assertSame('barisal', mb_strtolower($districtName), 'The address names Barishal, so that is the district.');
        $this->assertNotNull($shipping->division, 'The division must come from the districts reference row.');

        fwrite(STDOUT, PHP_EOL.'CHECKOUT_DISTRICT_FROM_ADDRESS_OK'.PHP_EOL);
    }

    private function mockNonBlockingServices(): void
    {
        $courier = Mockery::mock(CourierFraudService::class);
        $courier->shouldReceive('checkAndAttachToOrder')->andReturn(null);
        $this->app->instance(CourierFraudService::class, $courier);

        $facebook = Mockery::mock(FacebookTrackingService::class);
        $facebook->shouldReceive('isEnabled')->andReturn(false);
        $this->app->instance(FacebookTrackingService::class, $facebook);

        $tiktok = Mockery::mock(TikTokTrackingService::class);
        $tiktok->shouldReceive('isEnabled')->andReturn(false);
        $this->app->instance(TikTokTrackingService::class, $tiktok);

        $this->assertFalse(app(Ga4TrackingService::class)->isEnabled());
    }

    private function createProduct(): object
    {
        $id = DB::table('products')->insertGetId([
            'name' => 'Checkout District Product '.Str::random(6),
            'slug' => 'checkout-district-product-'.Str::random(8),
            'category_id' => 1,
            'brand_id' => null,
            'product_code' => 'CD-'.strtoupper(Str::random(8)),
            'purchase_price' => 250,
            'old_price' => 600,
            'new_price' => 500,
            'meta_description' => null,
            'description' => null,
            'topsale' => null,
            'feature_product' => null,
            'campaign_id' => null,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createdProductIds[] = $id;

        $product = DB::table('products')->where('id', $id)->first();

        $this->grantDefaultStock($product);

        return $product;
    }
}
