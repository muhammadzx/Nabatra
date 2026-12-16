@php
    $entries = $booking->transactions->filter(fn ($entry) =>
        in_array($entry->transaction_type, ['payment', 'refund', 'platform_advance', 'objection'], true)
        || ($entry->transaction_type === 'refund_adjustment' && $entry->reason));
    $showBookingPrices = $booking->children->count() > 1;
    $showEntryAmounts = $entries->count() > 1 || $entries->contains(fn ($entry) =>
        $entry->transaction_type !== 'payment' || $entry->amount !== $booking->total_price);
    $status = $booking->status;
    [$tone,$headline,$message] = match ($status) {
        'paid' => ['paid','Payment completed','Payment was recorded for this order.'],
        'pending' => ['pending','Awaiting payment','Payment is still pending for this order.'],
        'cancelled' => ['cancelled','Order cancelled','This order has been cancelled.'],
        'failed' => ['cancelled','Payment failed','Payment did not complete for this order.'],
        default => ['neutral',Str::headline($status),null],
    };
    $cancelledPayment = $entries->first(fn ($entry) => $entry->transaction_type === 'payment' && $entry->status === 'cancelled');
    if ($status === 'cancelled' && $cancelledPayment) {
        $headline = 'Checkout cancelled';
        $message = $cancelledPayment->reason ?: 'This order was cancelled during checkout.';
    }
    $reference = $booking->invoice_number ?? $booking->booking_number;
    $backUrl = auth()->user()?->role === 'admin' ? route('admin',['tab'=>'bookings','listing'=>'orders']) : route('account','transactions');
@endphp
<div class="booking-order stack">
    <div class="invoice-tools">
        <a href="{{ $backUrl }}">‹ Back to orders</a>
        <button type="button" class="btn secondary" data-print>Print invoice</button>
    </div>
    <article class="invoice-sheet">
        <div class="invoice-heading">
            <div><h1>Invoice</h1><span>{{ $reference }}</span></div>
            <div class="invoice-brand"><strong>Jordan</strong><span>Smart Tourism</span></div>
        </div>
        <dl class="invoice-totals">
            <div><dt>Order status</dt><dd class="invoice-{{ $tone }}">{{ Str::headline($status) }}</dd></div>
            <div><dt>Order total</dt><dd>JOD {{ $booking->total_price }}</dd></div>
            <div><dt>Bookings</dt><dd>{{ $booking->children->count() }}</dd></div>
        </dl>
        @if($message)
            <section class="invoice-state invoice-{{ $tone }}">
                <strong>{{ $headline }}</strong>
                <p>{{ $message }}</p>
            </section>
        @endif
        <section class="invoice-section booking-order__bookings" aria-labelledby="order-bookings">
            <div class="invoice-section-heading">
                <h2 id="order-bookings">Bookings in this order</h2>
                <span>{{ $booking->children->count() }} {{ Str::plural('booking',$booking->children->count()) }}</span>
            </div>
            @forelse($booking->children as $child)
                <div @class(['booking-order__booking', 'booking-order__booking--priced' => $showBookingPrices])>
                    <div>
                        <strong>{{ $child->service_name ?? $child->booking_number }}</strong>
                        @if($child->start_at)
                            <time datetime="{{ $child->start_at->toIso8601String() }}">{{ $child->start_at->format('d M Y, H:i') }}</time>
                        @endif
                    </div>
                    <span class="record-summary__status">{{ str($child->status)->headline() }}</span>
                    @if($showBookingPrices)<strong class="booking-order__money">JOD {{ $child->total_price }}</strong>@endif
                    <a class="btn secondary" href="{{ route('checkout', $child) }}">View booking</a>
                </div>
            @empty
                <p class="invoice-empty">No bookings in this order</p>
            @endforelse
        </section>
    <section class="panel booking-order__history" aria-labelledby="order-history">
        <h2 id="order-history">Transaction history</h2>
        @if($entries->isEmpty())
            <p class="muted">There are no transactions for this order.</p>
        @else
            <div class="table-scroll" role="region" aria-label="Order transactions" tabindex="0">
                <table class="data-table account-transactions">
                    <caption class="sr-only">Order transactions</caption>
                    <thead><tr><th scope="col">Type</th><th scope="col">Status</th>@if($showEntryAmounts)<th scope="col">Amount</th>@endif<th scope="col">Details</th></tr></thead>
                    <tbody>
                        @foreach($entries as $entry)
                            <tr>
                                <th scope="row">{{ str($entry->transaction_type)->headline() }}</th>
                                <td><span @class(['invoice-paid'=>in_array($entry->status,['succeeded','recorded'],true),'invoice-cancelled'=>in_array($entry->status,['cancelled','failed'],true),'invoice-pending'=>$entry->status==='pending'])>{{ Str::headline($entry->status) }}</span></td>
                                @if($showEntryAmounts)<td>{{ $entry->amount !== null ? 'JOD '.$entry->amount : '—' }}</td>@endif
                                <td>
                                    @if($entry->reason)<div>{{ $entry->reason }}</div>@endif
                                    @if($entry->admin_response)<div>{{ $entry->admin_response }}</div>@endif
                                    @if(!$entry->reason && !$entry->admin_response) — @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
        <div class="invoice-total-footer">
            <span>Order reference · {{ $booking->booking_number }}</span>
            <div><span>Order total</span><strong>JOD {{ $booking->total_price }}</strong></div>
        </div>
    </article>
    <p class="invoice-signature">Jordan Smart Tourism</p>
</div>
