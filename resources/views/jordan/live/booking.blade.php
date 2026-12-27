@extends('jordan.live.page', ['title' => $booking->booking_number])
@if($booking->record_type !== 'order')
    @section('body', 'inner tourism-theme reservation-page')
    @push('head')
        <link rel="stylesheet" href="{{ asset('jordan/booking-details.css') }}?v={{ filemtime(public_path('jordan/booking-details.css')) }}">
    @endpush
@endif
@section('platform')
@php
    $order = $booking->record_type === 'order';
    $owner = auth()->id() === $booking->user_id;
    $touristOwner = $owner && auth()->user()->role === 'tourist';
    $canViewReview = $touristOwner && $booking->review?->status === 'published';
    $canWriteReview = $touristOwner && $completed && !$booking->review;
    $canObject = $touristOwner && $completed && $booking->objection_deadline?->isFuture()
        && !$booking->transactions->contains('transaction_type', 'objection');
@endphp
@if($order)
    @include('jordan.live.booking-order')
@else
@php
    $entries = $booking->transactions->filter(fn ($entry) => $owner
        ? in_array($entry->transaction_type, ['payment', 'refund', 'platform_advance', 'objection'], true)
            || ($entry->transaction_type === 'refund_adjustment' && $entry->reason)
        : !$providerAccess || in_array($entry->transaction_type, ['provider_earning', 'platform_commission', 'refund_adjustment', 'cancellation_penalty', 'compensation', 'penalty_recovery'], true));
@endphp
<div class="reservation{{ $touristOwner ? ' tourist-reservation' : '' }}">
    @include('jordan.live.booking-summary')
    <div class="reservation-actions">
    @if(!$order && ($touristOwner || $providerAccess) && $booking->status === 'confirmed' && $booking->start_at?->isFuture())
        <section class="panel"><details><summary>{{ $providerAccess ? 'Cancel as provider' : 'Cancel booking' }}</summary>
            <form class="stack" method="POST" action="{{ route('checkout.cancel',$booking) }}">@csrf
                <p>{{ $providerAccess ? 'The traveler receives a full refund and separate 15% compensation.' : (($booking->start_at->getTimestamp() - now()->getTimestamp()) < 172800 ? 'A 15% penalty applies.' : 'A full refund applies.') }}</p>
                <label>Reason<textarea name="reason" required maxlength="1000"></textarea></label><div><button class="btn danger">Confirm cancellation</button></div>
            </form>
        </details></section>
        @if($touristOwner && $booking->service?->status === 'active' && !$booking->service->trashed()
            && $booking->service->provider?->verification_status === 'approved'
            && $booking->service->provider->user?->status === 'active'
            && $booking->service->category?->is_active && !$booking->service->category->is_deleted
            && ($booking->service->booking_type !== 'resource' || $resources->isNotEmpty()))
        <section class="panel"><details><summary>Reschedule</summary>
            <form class="stack" method="POST" action="{{ route('checkout.reschedule',$booking) }}">@csrf
                <p>No cancellation penalty. The new availability and any price difference are calculated by the server.</p>
                <label>New date and time<input type="datetime-local" name="start_at" value="{{ $booking->start_at->format('Y-m-d\TH:i') }}" required></label>
                @if($booking->service->pricing_type === 'night')<label>Nights<input type="number" name="quantity" min="1" max="30" value="{{ $booking->quantity }}" required></label>@endif
                @if($resources->isNotEmpty())<label>Resource<select name="resource_id"><option value="">Choose a resource</option>
                    @foreach($resources as $resource)<option value="{{ $resource->id }}" @selected($booking->resource_id === $resource->id)>{{ $resource->name }} · JOD {{ $resource->price }}</option>@endforeach
                </select></label>@endif
                <label>Additional payment scenario<select name="scenario"><option value="approved">Approved test payment</option><option value="declined">Declined test payment</option></select></label>
                <div><button class="btn">Confirm rescheduling</button></div>
            </form>
        </details></section>@endif
    @endif
    @if($canViewReview || $canWriteReview || $canObject)
        <div class="panel actions booking-detail__actions">
        @if($canViewReview)
        <button class="btn" type="button" popovertarget="booking-published-review">View review</button>
        <section class="panel booking-detail__popover booking-detail__review" id="booking-published-review" popover aria-labelledby="booking-published-review-title">
            <div class="booking-detail__section-head">
                <h2 id="booking-published-review-title">Your review</h2>
                <button class="btn secondary" type="button" popovertarget="booking-published-review" popovertargetaction="hide" aria-label="Close review">×</button>
            </div>
            <p class="booking-detail__review-rating" aria-label="{{ $booking->review->rating }} out of 5 stars">
                <span aria-hidden="true">★ {{ $booking->review->rating }} / 5</span>
            </p>
            <p>{{ $booking->review->comment }}</p>
        </section>
        @elseif($canWriteReview)
            <button class="btn" type="button" popovertarget="booking-review">Write a review</button>
            <section class="panel booking-detail__popover" id="booking-review" popover aria-labelledby="booking-review-title">
                <div class="booking-detail__section-head"><h2 id="booking-review-title">Write a review</h2><button class="btn secondary" type="button" popovertarget="booking-review" popovertargetaction="hide" aria-label="Close review form">×</button></div>
                <form method="POST" class="booking-detail__form" action="{{ route('checkout.review', $booking) }}">
                    @csrf
                    <fieldset class="booking-detail__ratings">
                        <legend>Rating</legend>
                        <div class="booking-detail__rating-options">
                            @foreach(range(1, 5) as $rating)
                                <label>
                                    <input class="sr-only" type="radio" name="rating" value="{{ $rating }}" @checked((int) old('rating', 5) === $rating) required>
                                    <span>{{ $rating }} <span aria-hidden="true">★</span></span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <label>Review<textarea name="comment" required maxlength="1500" rows="4">{{ old('comment') }}</textarea></label>
                    <div class="booking-detail__form-actions"><button class="btn">Publish review</button></div>
                </form>
            </section>
        @endif
        @if($canObject)
            <button class="btn secondary" type="button" popovertarget="booking-objection">Submit financial objection</button>
            <section class="panel booking-detail__popover" id="booking-objection" popover aria-labelledby="booking-objection-title">
                <div class="booking-detail__section-head"><h2 id="booking-objection-title">Submit financial objection</h2><button class="btn secondary" type="button" popovertarget="booking-objection" popovertargetaction="hide" aria-label="Close objection form">×</button></div>
                <form method="POST" class="booking-detail__form" action="{{ route('checkout.object', $booking) }}" enctype="multipart/form-data">
                    @csrf
                    <label>Reason<textarea name="reason" required maxlength="1500" rows="4">{{ old('reason') }}</textarea></label>
                    <label>Supporting evidence (optional)
                        <input name="evidence" type="file" accept=".pdf,.jpg,.jpeg,.png" aria-describedby="booking-evidence-formats">
                        <small class="muted" id="booking-evidence-formats">PDF, JPG or PNG, up to 5 MB.</small>
                    </label>
                    <div class="booking-detail__form-actions"><button class="btn">Submit objection</button></div>
                </form>
            </section>
        @endif
        </div>
    @endif
    @if($touristOwner && $alternatives->isNotEmpty())<section class="panel"><h2>Alternative services</h2>
        @foreach($alternatives as $alternative)<p><a class="text-link" href="{{ route('marketplace', ['detail' => $alternative->id,'replacement' => $booking->id]) }}">{{ $alternative->name }}</a></p>@endforeach
    </section>@endif
    </div>
</div>
@endif
@endsection
