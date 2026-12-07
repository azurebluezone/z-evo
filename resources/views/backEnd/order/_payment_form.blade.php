@php
    /*
     * One payment form for both admin order screens (order edit and invoice).
     *
     * The two pages had no write path for payments: the invoice only printed
     * the method and the edit screen's summary was read-only, so an admin
     * could not mark a COD/bKash payment as complete. The form posts to
     * OrderController::updatePayment(), which updates the payments row and
     * fires PaymentStatusChanged on a real status change.
     */
    /*
     * Embedded mode: the card renders inside another <form> (the order edit
     * page) but its controls belong to the external #orderPaymentForm through
     * the HTML5 form attribute. That keeps one visual card order - payment
     * above admin note above courier - without nesting forms.
     */
    $embedded = $embedded ?? false;

    $payment = $order->payment;
    $paymentStatus = (string) old('payment_status', $payment->payment_status ?? 'pending');
    $paymentMethods = collect($paymentMethods ?? [])
        ->filter()
        ->values()
        ->merge(['Cash On Delivery', 'bkash', 'nagad', 'card'])
        ->unique()
        ->values();
    $statusClass = match ($paymentStatus) {
        'paid' => 'bg-soft-success text-success',
        'pending' => 'bg-soft-warning text-warning',
        'failed', 'cancelled' => 'bg-soft-danger text-danger',
        default => 'bg-soft-secondary text-secondary',
    };
@endphp

<div class="card rounded-0 mb-4 {{ $paymentCardClass ?? '' }}" id="paymentCompletionCard">
    <div class="card-header border-bottom d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0 fw-semibold">Payment</h5>
        <span class="badge {{ $statusClass }}">{{ ucfirst($paymentStatus) }}</span>
    </div>
    <div class="card-body">
        <p class="text-muted small mb-4">
            Set the status to <strong>Paid</strong> once the money has arrived. The amount defaults to the order total.
        </p>

        @unless($embedded)
            <form action="{{ route('admin.order.payment.update', ['invoice_id' => $order->invoice_id]) }}" method="POST">
                @csrf
        @endunless

            <div class="row g-4">
                <div class="col-12 col-md-6 col-lg-3">
                    <div class="form-floating form-floating-outline">
                        <select class="form-select rounded-0" name="payment_status" id="paymentStatus" required @if($embedded) form="orderPaymentForm" @endif>
                            @foreach (['pending' => 'Pending', 'paid' => 'Paid', 'failed' => 'Failed', 'refunded' => 'Refunded', 'cancelled' => 'Cancelled'] as $value => $label)
                                <option value="{{ $value }}" @selected($paymentStatus === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <label for="paymentStatus">Payment Status</label>
                    </div>
                </div>

                <div class="col-12 col-md-6 col-lg-3">
                    <div class="form-floating form-floating-outline">
                        <input type="text" class="form-control rounded-0" name="payment_method" id="paymentMethod"
                               list="paymentMethodOptions" maxlength="55" required
                               @if($embedded) form="orderPaymentForm" @endif
                               value="{{ old('payment_method', $payment->payment_method ?? 'Cash On Delivery') }}"
                               placeholder="Cash On Delivery">
                        <label for="paymentMethod">Payment Method</label>
                    </div>
                    <datalist id="paymentMethodOptions">
                        @foreach ($paymentMethods as $method)
                            <option value="{{ $method }}"></option>
                        @endforeach
                    </datalist>
                </div>

                <div class="col-12 col-md-6 col-lg-3">
                    <div class="form-floating form-floating-outline">
                        <input type="number" class="form-control rounded-0" name="amount" id="paymentAmount"
                               min="0" step="0.01" required
                               @if($embedded) form="orderPaymentForm" @endif
                               value="{{ old('amount', $payment->amount ?? $order->amount) }}"
                               placeholder="0.00">
                        <label for="paymentAmount">Amount</label>
                    </div>
                </div>

                <div class="col-12 col-md-6 col-lg-3">
                    <div class="form-floating form-floating-outline">
                        <input type="text" class="form-control rounded-0" name="trx_id" id="paymentTrxId"
                               maxlength="55" value="{{ old('trx_id', $payment->trx_id ?? '') }}"
                               @if($embedded) form="orderPaymentForm" @endif
                               placeholder="Transaction ID">
                        <label for="paymentTrxId">Transaction ID</label>
                    </div>
                </div>

                <div class="col-12 col-md-6 col-lg-3">
                    <div class="form-floating form-floating-outline">
                        <input type="text" class="form-control rounded-0" name="sender_number" id="paymentSenderNumber"
                               maxlength="55" value="{{ old('sender_number', $payment->sender_number ?? '') }}"
                               @if($embedded) form="orderPaymentForm" @endif
                               placeholder="Sender number">
                        <label for="paymentSenderNumber">Sender Number</label>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end mt-4">
                <x-admin.button variant="primary" shape="square" ripple="true" type="submit" :form="$embedded ? 'orderPaymentForm' : null">
                    <i class="ri ri-save-line me-1"></i> Save Payment
                </x-admin.button>
            </div>

        @unless($embedded)
            </form>
        @endunless
    </div>
</div>
