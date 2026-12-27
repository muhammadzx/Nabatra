@php
    $entries = $booking->transactions->filter(fn ($entry) =>
        in_array($entry->transaction_type, ['payment', 'refund', 'platform_advance', 'objection'], true)
        || ($entry->transaction_type === 'refund_adjustment' && $entry->reason));
    $providers = $booking->children->pluck('service.provider.business_name')->filter()->unique()->values();
    $customerName = trim($booking->user?->first_name.' '.$booking->user?->last_name);
    $payments = $entries->where('transaction_type','payment')->where('status','succeeded');
    $refunds = $entries->where('transaction_type','refund')->where('status','succeeded');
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
<div class="booking-order stack{{ auth()->user()?->role === 'tourist' ? ' tourist-invoice' : '' }}">
    <div class="invoice-tools">
        <a href="{{ $backUrl }}">‹ Back to orders</a>
        <button type="button" class="btn secondary" data-print>Print invoice</button>
    </div>
    <article class="invoice-sheet">
        <div class="invoice-heading">
            <div><h1>Invoice</h1><span>{{ $reference }}</span></div>
            <div class="invoice-brand"><img src="{{ asset('images/branding/nabatra-logo.svg') }}" alt="Nabatra Smart Tourism"></div>
        </div>
        <div class="invoice-parties">
            <section>
                <h2>Customer</h2>
                <strong>{{ $customerName ?: '—' }}</strong>
                @if($booking->user?->email)<span>{{ $booking->user->email }}</span>@endif
            </section>
            <section>
                <h2>{{ $providers->count() > 1 ? 'Service providers' : 'Service provider' }}</h2>
                @forelse($providers as $provider)<strong>{{ $provider }}</strong>
                @empty<span>No provider recorded for this order</span>@endforelse
            </section>
            <section>
                <h2>Order details</h2>
                <span>{{ $booking->booking_number }}</span>
                @if($booking->created_at)<time datetime="{{ $booking->created_at->toIso8601String() }}">{{ $booking->created_at->format('d M Y, H:i') }}</time>@endif
            </section>
        </div>
        <dl class="invoice-totals">
            <div><dt>Order status</dt><dd class="invoice-{{ $tone }}">{{ Str::headline($status) }}</dd></div>
            <div><dt>Order total</dt><dd>JOD {{ $booking->total_price }}</dd></div>
            <div><dt>Bookings</dt><dd>{{ $booking->children->count() }}</dd></div>
            @if($payments->isNotEmpty())<div><dt>Amount paid</dt><dd>JOD {{ number_format($payments->sum('amount'),3) }}</dd></div>@endif
            @if($refunds->isNotEmpty())<div><dt>Amount refunded</dt><dd>JOD {{ number_format($refunds->sum('amount'),3) }}</dd></div>@endif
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
                <div class="booking-order__booking booking-order__booking--priced">
                    <div>
                        <strong>{{ $child->service_name ?? $child->booking_number }}</strong>
                        <span class="invoice-booking-meta">{{ $child->booking_number }}@if($child->service?->provider?->business_name) · {{ $child->service->provider->business_name }}@endif</span>
                        @if($child->resource?->name)<span class="invoice-booking-meta">{{ $child->resource->name }}</span>@endif
                        @if($child->start_at)
                            <time datetime="{{ $child->start_at->toIso8601String() }}">{{ $child->start_at->format('d M Y, H:i') }}@if($child->end_at) – {{ $child->end_at->format('d M Y, H:i') }}@endif</time>
                        @endif
                        @if($child->quantity || $child->participants_count)
                            <span class="invoice-booking-meta">@if($child->quantity)Quantity {{ $child->quantity }}@endif @if($child->participants_count)· Guests {{ $child->participants_count }}@endif</span>
                        @endif
                    </div>
                    <span class="record-summary__status">{{ str($child->status)->headline() }}</span>
                    <strong class="booking-order__money">JOD {{ $child->total_price }}</strong>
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
    <p class="invoice-signature">Nabatra Smart Tourism</p>
</div>
