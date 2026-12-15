@php
    $status = $completed ? 'completed' : $booking->status;
    $financial = $providerAccess || auth()->user()->role === 'admin';
    $back = $providerAccess ? 'provider' : ($financial ? 'admin' : 'account');
    $cancelled = $status === 'cancelled';
    $image = $booking->service?->media()->where('is_active',true)->where('is_deleted',false)
        ->orderByDesc('is_primary')->orderBy('sort_order')->first()?->image_path
        ?? $booking->service?->destination?->media->first()?->image_path ?? 'jordan/assets/terrain.webp';
    $money = fn($amount) => number_format((float)$amount,3).' JOD';
    $settlement = $booking->settlement_status;
    $showPayment = ($financial && ($cancelled ? $settlement : $entries->contains('transaction_type','provider_earning')))
        || ($cancelled && $entries->whereIn('transaction_type',['compensation','platform_advance','refund','cancellation_penalty'])->isNotEmpty());
    $net = fn($type,$party) => round($entries->where('transaction_type',$type)->sum('amount')
        - $entries->where('transaction_type','refund_adjustment')->where('source_party',$party)->sum('amount'),3);
@endphp
<div class="res-top">
    <div><a href="{{ route($back,'bookings') }}">‹ Back to bookings</a><h1>Booking Details</h1></div>
    @if(!$providerAccess && $booking->parent_id)<a class="btn secondary" href="{{ route('checkout',$booking->parent_id) }}">View invoice</a>@endif
</div>
<div @class(['res-grid','res-cancelled'=>$cancelled])>
    <div class="res-col">
        <section class="res-card res-service">
            <img src="{{ asset($image) }}" alt="" width="252" height="182">
            <div>
                <small>{{ $booking->booking_number }}</small>
                <h2>{{ $booking->service_name ?? $booking->service?->name ?? 'Booking' }}</h2>
                @if($booking->resource_name)<span>{{ $booking->resource_name }}</span>@endif
            </div>
            <dl class="res-facts">
                @if($booking->start_at)
                    <div><dt>Scheduled date</dt><dd>{{ $booking->start_at->format('d M Y') }}</dd></div>
                    <div><dt>Time</dt><dd>{{ $booking->start_at->format('H:i') }}</dd></div>
                @endif
                @if($booking->end_at)
                    <div><dt>{{ $booking->service?->pricing_type === 'night' ? 'Check-out' : 'Ends' }}</dt><dd>{{ $booking->end_at->format($booking->start_at?->isSameDay($booking->end_at) ? 'H:i' : 'd M Y · H:i') }}</dd></div>
                @endif
                <div><dt>Travelers</dt><dd>{{ $booking->participants_count }}</dd></div>
            </dl>
            <div class="res-price">
                <span class="res-badge" data-state="{{ $status }}">{{ str($status)->headline() }}</span>
                <div><small>Booking amount</small><strong>{{ number_format((float)$booking->total_price,3) }} <span>JOD</span></strong></div>
                @if($booking->service_id && \App\Services\Catalog::services()->whereKey($booking->service_id)->exists())
                    <a href="{{ route('marketplace',['detail'=>$booking->service_id]) }}">View service ↗</a>
                @endif
            </div>
        </section>
        @if($entries->isNotEmpty())
            <section class="res-card res-history">
                <h2>Transaction history <small>{{ $entries->count() }} {{ Str::plural('transaction',$entries->count()) }}</small></h2>
                <table>
                    <thead><tr><th>Transaction type</th><th>Amount</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach($entries as $entry)
                            <tr>
                                <td>{{ str($entry->transaction_type)->headline() }}
                                    @if($entry->reason && $entry->reason !== $booking->cancellation_reason)<small>Reason · {{ $entry->reason }}</small>@endif
                                    @if($entry->admin_response)<small>Response · {{ $entry->admin_response }}</small>@endif
                                </td>
                                <td>{{ $entry->amount !== null ? $money($entry->amount) : '—' }}</td>
                                <td data-state="{{ $entry->status }}">{{ str($entry->status)->headline() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif
    </div>
    <div class="res-col">
        @if($showPayment || $booking->cancellation_reason)
        <section class="res-card res-summary">
            @if($booking->cancellation_reason)
                <p class="res-reason"><strong>Cancellation reason</strong> {{ $booking->cancellation_reason }}</p>
            @endif
            @if($showPayment)
            <div class="res-payment-body">
            <h2>Payment summary</h2>
            <dl class="res-payment">
                @if($cancelled)
                    @foreach([($financial ? 'compensation' : 'platform_advance') => 'Compensation recorded', 'cancellation_penalty' => 'Cancellation penalty', 'refund' => 'Refund'] as $type => $caption)
                        @php
                            $amount = $entries->where('transaction_type',$type)->where('status','!=','failed')->sum('amount');
                        @endphp
                        @if($amount > 0)<div><dt>{{ $caption }}</dt><dd>{{ $money($amount) }}</dd></div>@endif
                    @endforeach
                    @if($financial && $settlement)
                        <div class="res-stop"><dt>Settlement status</dt><dd data-state="{{ $settlement }}">@if($settlement === 'cancelled')⊗ @endif{{ ucfirst($settlement) }}</dd></div>
                    @endif
                @elseif($financial && $entries->contains('transaction_type','provider_earning'))
                    <div><dt>Platform commission</dt><dd>−{{ $money($net('platform_commission','platform')) }}</dd></div>
                    <div class="res-net"><dt>Provider earnings</dt><dd>{{ $money($net('provider_earning','provider')) }}</dd></div>
                @endif
            </dl>
            </div>
            @endif
        </section>
        @endif
        @if(!$cancelled && $financial && $settlement)
            <section class="res-card res-settlement">
                <h2>Settlement details</h2>
                @if($settlement === 'cancelled')
                    <p data-state="cancelled">Settlement cancelled</p>
                @else
                    @if($booking->settlement_due_at)
                        <dl class="res-due"><dt>Settlement due</dt><dd>{{ $booking->settlement_due_at->format('d F Y') }}</dd></dl>
                    @endif
                    @php
                        $stage = $settlement === 'settled' ? 3 : ($completed || $settlement === 'frozen' ? 2 : 1);
                        $steps = [$completed ? 'Completed' : 'Scheduled', $settlement === 'frozen' ? 'Frozen' : 'Pending', 'Settled'];
                    @endphp
                    <ol class="res-progress">
                        @foreach($steps as $step)
                            <li @class(['done'=>$loop->iteration < $stage || ($stage === 3 && $loop->last)]) @if($stage === $loop->iteration) aria-current="step" @endif>
                                <span aria-hidden="true">{{ $loop->iteration < $stage || $stage === 3 ? '✓' : $loop->iteration }}</span>{{ $step }}
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        @endif
    </div>
</div>
