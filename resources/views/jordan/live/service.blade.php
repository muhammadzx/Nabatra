@extends('jordan.live.page', ['title' => $service->name])
@section('platform')
<nav class="crumb"><a href="{{ route('marketplace') }}">Experiences</a></nav>
@include('jordan.live.banner', ['heading' => $service->name, 'eyebrow' => str($service->service_type)->headline().' · '.($service->destination?->name ?? 'Jordan'), 'summary' => $service->description, 'scene' => 'services'])
<div class="split"><div class="stack">
    <img class="detail-image" src="{{ asset($service->media->first()?->image_path ?? $service->destination?->media->first()?->image_path ?? 'jordan/assets/terrain.webp') }}" alt="{{ $service->name }}">
    <section class="panel stack"><h2>About the experience</h2>
        @include('jordan.live.record-summary', ['title' => $service->provider->business_name, 'status' => 'Verified provider', 'facts' => ['Languages' => $service->provider->languages->pluck('language_code')->join(', ')]])
        <p>{{ $service->provider->description }}</p><p>{{ $service->requirements }}</p>
        @if($service->service_type === 'restaurant' && $service->provider->menu_url)<a class="text-link" href="{{ $service->provider->menu_url }}" rel="noopener noreferrer">View external menu</a>@endif
        @foreach($resources as $resource)
            <details class="record-summary--nested">
                <summary class="record-summary__toggle"><span>{{ $resource->name }}</span><span class="record-summary__status">Up to {{ $resource->capacity }} travelers</span></summary>
                <p>{{ $resource->description }}</p><p>JOD {{ $resource->price }}</p>
            </details>
        @endforeach
    </section>
    <section class="panel" id="traveler-reviews"><h2>Traveler reviews</h2>
        <div class="destination-reviews__grid">
            @forelse($service->bookings->pluck('review')->filter() as $review)
                <article class="destination-review">
                    <strong class="destination-review__rating"><span aria-hidden="true">★</span> {{ $review->rating }} / 5</strong>
                    @if($review->comment)<blockquote>{{ $review->comment }}</blockquote>@endif
                </article>
            @empty<p class="empty">There are no published reviews.</p>@endforelse
        </div>
    </section>
</div><aside class="panel stack">
    <h2>Book this experience</h2><p><strong>JOD {{ $service->price }}</strong> / {{ $service->pricing_type }}</p>
    <form method="GET" class="stack service-booking-form" action="{{ route('checkout.preview') }}">
        <input type="hidden" name="service_id" value="{{ $service->id }}">
        @if(request('replacement'))<input type="hidden" name="replacement_for_id" value="{{ request('replacement') }}">@endif
        <label>Date and time in Jordan<input type="datetime-local" required name="start_at" value="{{ request('date') ? request('date').'T'.($service->pricing_type === 'night' ? '15:00' : ($service->booking_type === 'full_day' ? '08:00' : '12:00')) : '' }}"></label>
        <label>Travelers<input type="number" name="participants_count" min="1" max="{{ $service->max_participants ?? 100 }}" value="{{ request('people', 2) }}" required></label>
        @if($service->pricing_type === 'night')<label>Nights<input name="quantity" type="number" min="1" max="30" value="1" required></label>@endif
        @if($resources->isNotEmpty())
            <label>Resource<select name="resource_id" @required($service->booking_type === 'resource')><option value="">{{ $service->booking_type === 'full_day' ? 'No vehicle' : 'Choose a resource' }}</option>
                @foreach($resources as $resource)<option value="{{ $resource->id }}">{{ $resource->name }} · JOD {{ $resource->price }}</option>@endforeach
            </select></label>
        @endif
        <button class="btn">Review booking</button>
    </form>
    @auth<form method="POST" action="{{ route('account.favorite', ['service', $service->id]) }}">@csrf<button class="btn secondary">Toggle favorite</button></form>@endauth
</aside></div>
@endsection
