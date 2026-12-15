@extends('frontend.layouts.app')
@section('title','Order Success')
@section('content')
@push('css')
 <link rel="stylesheet" href="{{ asset('assets/templates/basic/css/checkout-steps.css') }}">
 <style>
  .os-wrap{background:#fff;border:1px solid rgba(0,0,0,.08);border-radius:6px;padding:18px;color:#000}
  .os-msg{display:flex;gap:14px;align-items:flex-start}
  .os-msg-media{width:64px;height:64px;flex:0 0 auto;border:1px solid rgba(0,0,0,.08);border-radius:6px;display:flex;align-items:center;justify-content:center;background:#f8fafc}
  .os-msg-media img{max-width:46px;width:100%;height:auto}
  .os-msg-title{margin:0;font-weight:900;font-size:1.25rem;line-height:1.25;color:#000}
  .os-msg-sub{margin:6px 0 0 0;color:#000;opacity:.75;font-weight:600}
  .os-anim{animation:osFadeUp .55s ease-out both}
  .os-anim.delay{animation-delay:.12s}
  @keyframes osFadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}

  .os-table{border:1px solid rgba(0,0,0,.08);border-radius:6px;overflow:hidden}
  .os-table .table{margin:0}
  .os-table td,.os-table th{color:#000}

  @media (max-width:576px){
    .os-wrap{padding:20px 16px}
    .os-msg{flex-direction:column;align-items:center;text-align:center;gap:10px}
    .os-msg-media{width:80px;height:80px}
    .os-msg-media img{max-width:58px}
    .os-msg-title{font-size:1.125rem}
  }
 </style>
@endpush

@php
    $paymentMethod = optional($order->payment)->payment_method;
    $shippingName = optional($order->shipping)->name;
    $shippingPhone = optional($order->shipping)->phone;
    $shippingAddress = optional($order->shipping)->address;
    $shippingArea = optional($order->shipping)->area;
    $subtotal = 0;
    foreach (($order->orderdetails ?? []) as $d) {
        $subtotal += ((float) ($d->sale_price ?? 0)) * ((int) ($d->qty ?? 0));
    }
    $discount = (float) ($order->discount ?? 0);
    $shipping = (float) ($order->shipping_charge ?? 0);
    $grandTotal = (float) ($order->amount ?? ($subtotal + $shipping - $discount));
@endphp

<main>
    <div class="container py-60">
        <div class="row justify-content-center">
            <div class="col-xl-10">
                <div id="order-confirmation-root">
                    <div class="os-wrap mb-4">
                        <div class="os-msg">
                            <div class="os-msg-media os-anim">
                                <img src="{{ asset('assets/templates/basic/images/order-completed.gif') }}" alt="Order Completed">
                            </div>
                            <div>
                                <h3 class="os-msg-title os-anim">Your order has been placed successfully!</h3>
                                <p class="os-msg-sub os-anim delay">Our representative will contact you soon. Thank you for shopping with us.</p>
                            </div>
                        </div>
                    </div>

                    <h5 class="my-3">Order Details</h5>
                    <div class="os-table mb-4">
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle">
                                <tbody>
                                <tr>
                                    <th style="width: 30%;">Invoice ID</th>
                                    <td><strong>{{ $order->invoice_id ?? $order->id }}</strong></td>
                                </tr>
                                <tr>
                                    <th>Date</th>
                                    <td>{{ optional($order->created_at)->format('d-m-y h:i A') }}</td>
                                </tr>
                                <tr>
                                    <th>Phone</th>
                                    <td>{{ $shippingPhone ?: 'N/A' }}</td>
                                </tr>
                                <tr>
                                    <th>Payment</th>
                                    <td>{{ $paymentMethod ?: 'N/A' }}</td>
                                </tr>
                                <tr>
                                    <th>Delivery Area</th>
                                    <td>{{ $shippingArea ?: 'N/A' }}</td>
                                </tr>
                                <tr>
                                    <th>Address</th>
                                    <td>
                                        <div><strong>{{ $shippingName ?: 'N/A' }}</strong></div>
                                        <div>{{ $shippingAddress ?: '' }}</div>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Total</th>
                                    <td><strong>৳ {{ number_format($grandTotal, 0) }}</strong></td>
                                </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                  <div class="d-flex flex-wrap gap-2 justify-content-center mb-4">
                        <button type="button" class="btn btn-outline--light h-45" id="orderScreenshotBtn">Screenshot</button>
                        <button type="button" class="btn btn-outline--light h-45" id="orderPdfBtn">Download PDF</button>
                        <a href="{{ route('home') }}" class="btn btn-outline--light h-45">Go To Home</a>
                    </div>

                </div>
            </div>
        </div>
    </div>
</main>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
<script>
    (function () {
        const root = document.getElementById('order-confirmation-root');
        const screenshotBtn = document.getElementById('orderScreenshotBtn');
        const pdfBtn = document.getElementById('orderPdfBtn');
        if (!root || !screenshotBtn || !pdfBtn) { return; }
        const safeFileName = (name) => (name || 'order').toString().replace(/[^a-z0-9\-_]+/gi, '-').replace(/-+/g, '-').replace(/(^-|-$)/g, '').toLowerCase();
        const fileBase = safeFileName(@json(($order->invoice_id ?? ('order-' . $order->id))));
        screenshotBtn.addEventListener('click', async () => {
            const canvas = await html2canvas(root, { scale: 2, useCORS: true });
            const link = document.createElement('a');
            link.href = canvas.toDataURL('image/png');
            link.download = `${fileBase}.png`;
            document.body.appendChild(link); link.click(); link.remove();
        });
        pdfBtn.addEventListener('click', async () => {
            const canvas = await html2canvas(root, { scale: 2, useCORS: true });
            const imgData = canvas.toDataURL('image/png');
            const { jsPDF } = window.jspdf;
            const pdf = new jsPDF('p', 'mm', 'a4');
            const pageWidth = pdf.internal.pageSize.getWidth();
            const pageHeight = pdf.internal.pageSize.getHeight();
            const imgProps = pdf.getImageProperties(imgData);
            const imgWidth = pageWidth;
            const imgHeight = (imgProps.height * imgWidth) / imgProps.width;
            let heightLeft = imgHeight; let position = 0;
            pdf.addImage(imgData, 'PNG', 0, position, imgWidth, imgHeight, undefined, 'FAST');
            heightLeft -= pageHeight;
            while (heightLeft > 0) {
                position = heightLeft - imgHeight; pdf.addPage();
                pdf.addImage(imgData, 'PNG', 0, position, imgWidth, imgHeight, undefined, 'FAST');
                heightLeft -= pageHeight;
            }
            pdf.save(`${fileBase}.pdf`);
        });
    })();
</script>
@endpush
