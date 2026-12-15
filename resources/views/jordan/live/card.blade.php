@php($serviceCard = $record instanceof \App\Models\Service)
@php($image = $record->media->first()?->image_path ?? ($serviceCard ? $record->destination?->media->first()?->image_path : null) ?? 'jordan/assets/terrain.webp')
<article @class(['listing', 'nearby-service-card' => $nearbyCard ?? false])>
    @if($nearbyCard ?? false)<div class="nearby-service-card__front" data-nearby-front>@endif
    <img src="{{ asset($image) }}" alt="{{ $record->name }}" loading="lazy" width="640" height="320">
    <div class="content">
        <p class="kicker">{{ $serviceCard ? str($record->service_type)->headline().' · '.($record->destination?->name ?? 'Jordan') : $record->category->name.' · '.$record->governorate }}</p>
        <h3>@if($nearbyCard ?? false){{ $record->name }}@else<a href="{{ route($serviceCard ? 'marketplace' : 'destinations', $record->id) }}">{{ $record->name }}</a>@endif</h3>
        @if($serviceCard)<p><strong>JOD {{ number_format((float) $record->price, 3) }}</strong> / {{ $record->pricing_type }}</p>@endif
        @unless($nearbyCard ?? false)
            <p>{{ \Illuminate\Support\Str::limit($record->description ?? '', 165) }}</p>
        @endunless
        @if($serviceCard && isset($tripSelection))
            @include('jordan.live.trip-service-form', ['service' => $record])
        @elseif($nearbyCard ?? false)
            <a class="btn secondary nearby-service-card__link" data-nearby-flip href="{{ route('marketplace', $record->id) }}" aria-label="View details for {{ $record->name }}">View details</a>
        @endif
    </div>
    @if($nearbyCard ?? false)
        </div>
        <div class="content nearby-service-card__back" data-nearby-back inert>
            <h3>{{ $record->name }}</h3>
            <p>{{ $record->description }}</p>
            @if($record->duration_minutes)<p>{{ $record->duration_minutes }} minutes</p>@endif
            @if($record->requirements)<p>{{ $record->requirements }}</p>@endif
            <div class="actions">
                <a class="btn" href="{{ route('marketplace', $record->id) }}">Open service</a>
                <button class="btn secondary" type="button" data-nearby-back-button>Back</button>
            </div>
        </div>
    @endif
</article>
