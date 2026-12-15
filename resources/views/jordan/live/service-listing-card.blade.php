@php
    $servicePhoto = $service->media->first()?->image_path;
    $placePhoto = $service->destination?->media->first()?->image_path;
    $image = $servicePhoto ?: ($placePhoto ?: 'jordan/assets/terrain.webp');
    $imageAlt = $servicePhoto ? $service->name : ($placePhoto ? 'View of '.$service->destination->name : '');
    $url = route('marketplace', $service);
    $price = rtrim(rtrim(number_format((float) $service->price, 3, '.', ','), '0'), '.');
    $rating = $service->published_reviews_avg_rating;
@endphp
<article class="listing service-listing-card">
    <div class="service-listing-card__media">
        <img src="{{ asset($image) }}" alt="{{ $imageAlt }}" width="640" height="360" decoding="async" loading="{{ $eagerImage ? 'eager' : 'lazy' }}">
        @auth
            <form method="POST" action="{{ route('account.favorite', ['service', $service->id]) }}">
                @csrf
                <button class="destination-save" type="submit" aria-label="Toggle favorite for {{ $service->name }}" title="Toggle favorite">
                    <span aria-hidden="true">♡</span>
                </button>
            </form>
        @endauth
    </div>
    <div class="content">
        <p class="service-listing-card__meta">
            <span class="kicker">{{ str($service->service_type)->headline() }}</span>
            <span class="muted service-listing-card__location" title="{{ $service->destination?->name ?? 'Jordan' }}">{{ $service->destination?->name ?? 'Jordan' }}</span>
        </p>
        <h3 title="{{ $service->name }}">{{ $service->name }}</h3>
        <p class="service-listing-card__description muted">{{ filled($service->description) ? $service->description : 'See service details for more information.' }}</p>
        <div class="service-listing-card__price">
            <div><strong>{{ $price }} JOD</strong> <span class="muted">/ {{ $service->pricing_type }}</span></div>
            <a class="text-link" href="{{ $url }}#traveler-reviews" aria-label="Reviews for {{ $service->name }}">@if($rating !== null)★ {{ number_format((float) $rating, 1) }} / 5 @else Reviews @endif</a>
        </div>
        <a class="btn service-listing-card__details" href="{{ $url }}" aria-label="View details for {{ $service->name }}">View Details</a>
    </div>
</article>
