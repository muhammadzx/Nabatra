@php($serviceCard = $record instanceof \App\Models\Service)
@php($image = $record->media->first()?->image_path ?? ($serviceCard ? $record->destination?->media->first()?->image_path : null) ?? 'jordan/assets/terrain.webp')
<article class="listing">
    <img src="{{ asset($image) }}" alt="{{ $record->name }}" loading="lazy" width="640" height="320">
    <div class="content">
        <p class="kicker">{{ $serviceCard ? str($record->service_type)->headline().' · '.($record->destination?->name ?? 'Jordan') : $record->category->name.' · '.$record->governorate }}</p>
        <h3><a href="{{ route($serviceCard ? 'marketplace' : 'destinations', $record->id) }}">{{ $record->name }}</a></h3>
        @if($serviceCard)<p><strong>JOD {{ number_format((float) $record->price, 3) }}</strong> / {{ $record->pricing_type }}</p>@endif
        <p>{{ \Illuminate\Support\Str::limit($record->description ?? '', 165) }}</p>
        @if($serviceCard && isset($tripSelection))
            @include('jordan.live.trip-service-form', ['service' => $record])
        @endif
    </div>
</article>
