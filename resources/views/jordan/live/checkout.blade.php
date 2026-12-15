@extends('jordan.live.page', ['title' => 'Checkout'])
@section('platform')
@include('jordan.live.banner', ['heading' => $trip?->title ?? 'Review your booking', 'eyebrow' => 'Checkout', 'scene' => 'services', 'summary' => 'Availability is checked again at payment. All items in a trip are confirmed together.'])
<div class="split">
    <section class="panel stack"><h2>Booking summary</h2>
        @if($conflicts)
            <div role="alert" class="error-msg">
                <strong>Adjust these times before booking</strong>
                <ul>
                    @foreach($conflicts as $conflict)
                        <li><a class="text-link" href="{{ route('planner', ['trip' => $trip, 'edit_item' => $conflict['service_item_id']]) }}#trip-day-{{ $conflict['day'] }}">{{ $conflict['message'] }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if($failure)
            <p role="alert" class="error-msg">{{ $failure }}</p>
            @if($trip)<a class="btn secondary" href="{{ route('planner',$trip) }}">Edit the preserved itinerary</a>@endif
            @if($alternatives->isNotEmpty())<h3>Similar experiences</h3>
                <ul>@foreach($alternatives as $alternative)<li><a class="text-link" href="{{ route('marketplace',$alternative->id) }}">{{ $alternative->name }}</a></li>@endforeach</ul>
            @endif
        @else
            @foreach($items as $item)<div class="record-summary--nested">@include('jordan.live.record-summary', ['title' => $item->title, 'facts' => ['Scheduled for' => $item->start_at->format('d M Y, H:i'), 'Price' => 'JOD '.($item->total_price ?? $item->estimated_cost)]])</div>@endforeach
            <strong>Total JOD {{ number_format((float) $items->sum(fn($item) => $item->total_price ?? $item->estimated_cost), 3) }}</strong>
        @endif
    </section>
    <section class="panel stack"><h2>Payment</h2>
        <p class="notice">Test payments only. No card details are collected.</p>
        <details><summary>Cancellation terms</summary><p>Cancel at least 48 hours before the start for a full refund. Later cancellation incurs 15% until the service begins. Rescheduling the same service incurs no cancellation penalty.</p></details>
        @unless($failure || $conflicts)
        <form method="POST" action="{{ route('checkout.store') }}" class="stack">
            @csrf<input type="hidden" name="idempotency_key" value="{{ $token }}">
            @if($trip)<input type="hidden" name="trip_id" value="{{ $trip->id }}">
            @else @foreach($purchase as $field => $value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach @endif
            <label>Payment scenario<select name="scenario"><option value="approved">Approved test payment</option><option value="declined">Declined test payment</option></select></label>
            <button class="btn">Pay and confirm</button>
        </form>
        @endunless
    </section>
</div>
@endsection
