@php
    $entries = $booking->transactions->filter(fn ($entry) =>
        in_array($entry->transaction_type, ['payment', 'refund', 'platform_advance', 'objection'], true)
        || ($entry->transaction_type === 'refund_adjustment' && $entry->reason));
    $showBookingPrices = $booking->children->count() > 1;
    $showEntryAmounts = $entries->count() > 1 || $entries->contains(fn ($entry) =>
        $entry->transaction_type !== 'payment' || $entry->amount !== $booking->total_price);
@endphp
<div class="booking-order stack">
    <header class="tourism-banner tourism-banner--services booking-order__header">
        <div>
            <h1>Invoice</h1>
            <p class="booking-order__reference">{{ $booking->invoice_number ?? $booking->booking_number }}</p>
        </div>
        <div class="booking-order__totals">
            <span class="record-summary__status booking-order__status{{ $booking->status === 'paid' ? ' booking-order__status--paid' : '' }}">
                {{ str($booking->status)->headline() }}
            </span>
            <div><span class="muted">Order total</span> <strong class="booking-order__money">JOD {{ $booking->total_price }}</strong></div>
            @if($booking->start_at)
                <time datetime="{{ $booking->start_at->toIso8601String() }}">{{ $booking->start_at->format('d M Y, H:i') }}</time>
            @endif
            <div class="actions">
                <button type="button" class="btn" data-print>Print invoice</button>
            </div>
        </div>
    </header>
        <section class="panel booking-order__bookings" aria-labelledby="order-bookings">
            <h2 id="order-bookings">Bookings in this order</h2>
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
                <p class="muted">There are no bookings in this order.</p>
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
                                <td><span class="record-summary__status">{{ str($entry->status)->headline() }}</span></td>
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
</div>
