@extends('jordan.live.page', ['title' => $place->name])
@section('platform')
<nav class="crumb"><a href="{{ route('destinations') }}">Destinations</a></nav>
@include('jordan.live.banner', ['heading' => $place->name, 'eyebrow' => $place->category->name.' · '.$place->governorate, 'summary' => $place->description, 'scene' => 'heritage'])
<div class="destination-detail">
    <img class="detail-image destination-detail__image" src="{{ asset($place->media->first()?->image_path ?? 'jordan/assets/terrain.webp') }}" alt="{{ $place->name }}">
    @if($place->media->count()>1)<div class="gallery destination-detail__gallery">@foreach($place->media->skip(1) as $image)<img src="{{ asset($image->image_path) }}" alt="{{ $place->name }}" loading="lazy">@endforeach</div>@endif
    <div class="destination-detail__panels">
    <aside class="panel destination-visit">
        <h2>Plan your visit</h2>
        <dl class="destination-visit__facts">
            <div>
                <dt>Suggested duration</dt>
                @php
                    $duration = $place->recommended_duration;
                    $hours = intdiv((int) $duration, 60);
                    $minutes = (int) $duration % 60;
                @endphp
                <dd>
                    @if($duration === null)
                        Varies
                    @else
                        @if($hours){{ $hours }} {{ Str::plural('hour', $hours) }}@endif
                        @if($minutes || !$hours){{ $minutes }} {{ Str::plural('minute', $minutes) }}@endif
                    @endif
                </dd>
            </div>
            <div><dt>Entry fee</dt><dd>{{ $place->entry_fee === null ? 'Varies' : 'JOD '.number_format((float) $place->entry_fee,3) }}</dd></div>
        </dl>
        <div class="actions destination-detail__actions">
        <a class="btn" href="{{ route('planner', ['destination' => $place->id]) }}">Add to new trip</a>
        @if($place->official_url)<a class="btn secondary" href="{{ $place->official_url }}" rel="noopener noreferrer">Official visitor information</a>@endif
        @auth<form method="POST" action="{{ route('account.favorite', ['destination', $place->id]) }}">@csrf<button class="btn secondary">Toggle favorite</button></form>@endauth</div>
    </aside>
        <section class="panel destination-history">
            <h2>History and highlights</h2>
            <p>{{ $place->history }}</p>
            <p>{{ $place->famous_for }}</p>
            @if($services->total() || $reviews->total())
                <nav class="actions destination-detail__actions" aria-label="Explore this destination">
                    @if($services->total())<a class="btn secondary" href="#nearby-experiences">Nearby experiences</a>@endif
                    @if($reviews->total())<a class="btn secondary" href="#traveler-reviews">Traveler reviews</a>@endif
                </nav>
            @endif
        </section>
    </div>
</div>
<h2 id="nearby-experiences">Nearby experiences and guides</h2>
<div class="grid">@forelse($services as $record) @include('jordan.live.card', ['nearbyCard' => true]) @empty <p class="empty">There are no current listings for this destination.</p> @endforelse</div>
@include('jordan.live.pager', ['records' => $services, 'centered' => true])
<section class="panel stack destination-reviews" id="traveler-reviews">
    <h2>Reviews of experiences at this destination</h2>
    @if($reviews->isNotEmpty())
        <div class="destination-reviews__grid">
            @foreach($reviews as $review)
                <article class="destination-review">
                    <div class="destination-review__meta">
                        <strong class="destination-review__rating"><span aria-hidden="true">★</span> {{ $review->rating }} / 5</strong>
                        @if($review->created_at)<time datetime="{{ $review->created_at->toDateString() }}">{{ $review->created_at->format('d M Y') }}</time>@endif
                    </div>
                    @if($review->booking->service)
                        <h3><a href="{{ route('marketplace', $review->booking->service) }}">{{ $review->booking->service->name }}</a></h3>
                    @endif
                    @if($review->comment)<blockquote>{{ $review->comment }}</blockquote>@endif
                </article>
            @endforeach
        </div>
    @else
        <p class="empty">There are no published experience reviews for this destination.</p>
    @endif
    @include('jordan.live.pager', ['records' => $reviews, 'centered' => true])
</section>
@endsection
@push('scripts')
<script type="module" src="{{ asset('jordan/nearby-cards.js') }}"></script>
@endpush
