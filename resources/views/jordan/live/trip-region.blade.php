@php
    $anchor = $regionItems->first();
    $regionId = 'trip-region-'.$day.'-'.md5($governorate);
    $image = $anchor->destination->media->first()?->image_path ?? 'jordan/assets/terrain.webp';
    $placeNames = $regionItems->pluck('destination.name')->unique()->join(' · ');
    $serviceCount = $regionItems->whereNotNull('service_id')->count();
@endphp
<article class="trip-region-card">
    <img src="{{ asset($image) }}" alt="" loading="lazy">
    <div class="trip-region-card__body">
        <h3>{{ $governorate }}</h3>
        <p>{{ $placeNames }}</p>
        <p class="muted">{{ $serviceCount }} {{ Str::plural('service', $serviceCount) }} · {{ $money($regionItems->sum('estimated_cost')) }} estimated</p>
        <button type="button" class="btn secondary" data-trip-region-open="{{ $regionId }}">View details</button>
    </div>
    @if($editable && $regionItems->every(fn ($item) => $item->bookings->isEmpty()))
        <form class="trip-region-card__remove" method="POST" action="{{ route('planner.remove-region', [$trip, $anchor]) }}" data-trip-form
            data-trip-confirm="Remove {{ $governorate }} and all its stops and services from day {{ $day }}?">
            @csrf @method('DELETE')
            <button type="submit" class="btn secondary" aria-label="Remove {{ $governorate }} from day {{ $day }}"><span class="trip-region-card__remove-icon" aria-hidden="true"></span></button>
        </form>
    @endif
</article>

<dialog id="{{ $regionId }}" class="trip-picker trip-region-dialog" aria-labelledby="{{ $regionId }}-title" data-trip-region="{{ $day }}">
    <div class="trip-picker__header">
        <h2 id="{{ $regionId }}-title">{{ $governorate }}</h2>
        <button type="button" class="btn secondary" data-trip-region-close aria-label="Close details">×</button>
    </div>
    <p>Day {{ $day }} · {{ $placeNames }}</p>
    <p data-trip-region-feedback role="status" hidden></p>
    @if($editable)
        <div class="actions trip-region-dialog__actions">
            <button type="button" class="btn" data-trip-picker-day="{{ $day }}" data-picker-governorate="{{ $governorate }}" data-picker-start-tab="services">+ Add service</button>
            <button type="button" class="btn secondary" data-trip-picker-day="{{ $day }}" data-picker-governorate="{{ $governorate }}" data-picker-start-tab="places">+ Add place</button>
        </div>
    @endif
    <h3>Places, services and bookings</h3>
    <ol class="trip-schedule">
        @foreach($regionItems as $item)
            @include('jordan.live.trip-workspace-stop', ['dayItems' => $regionItems->where('destination_id', $item->destination_id)])
        @endforeach
    </ol>
</dialog>
