@php
    $service = $item->service;
    $place = $item->destination;
    $booking = $item->bookings->first();
    $image = $service?->media->first()?->image_path ?? $place?->media->first()?->image_path;
    $type = $item->item_type;
    $serviceStop = $service ? $dayItems->where('item_type', 'destination')->firstWhere('destination_id', $item->destination_id) : null;
    $sameTime = $dayItems->filter(fn ($other) => $other->start_at?->toDateTimeString() === $item->start_at?->toDateTimeString())->values();
    $position = $sameTime->search(fn ($other) => $other->is($item));
    $canReorder = $editable && $sameTime->count() > 1;
    $icon = match ($service?->service_type ?? $type) {
        'destination' => '⌖', 'hotel', 'camp', 'guesthouse' => '▤', 'guide' => '◇',
        'restaurant' => '♨', 'activity' => '✦', default => '≋',
    };
    $pickerUrl = $serviceStop ? route('marketplace.trip', [$trip, $serviceStop, $item]) : '#add-trip-stop';
    $detailUrl = $service ? route('marketplace', $service) : ($place ? route('destinations', $place) : null);
@endphp
<li class="trip-schedule-item" data-schedule-item="{{ $item->id }}" data-schedule-time="{{ $item->start_at?->toDateTimeString() ?? 'flexible' }}">
    <div class="trip-schedule-time">
        @if($item->start_at)
            <time datetime="{{ $item->start_at->toIso8601String() }}">{{ $item->start_at->format('H:i') }}</time>
        @else
            <span>Flexible</span>
        @endif
    </div>
    <article class="trip-schedule-card trip-schedule-card--{{ $type }}">
        <div class="trip-schedule-card__top">
            @if($type !== 'expense' && $image)
                <img src="{{ asset($image) }}" alt="" width="144" height="110" loading="lazy">
            @else
                <span class="trip-schedule-icon" aria-hidden="true">{{ $icon }}</span>
            @endif
            <div class="trip-schedule-card__copy">
                <p class="kicker">@if($type !== 'expense' && $image)<span aria-hidden="true">{{ $icon }}</span> @endif{{ $service ? str($service->service_type)->headline() : ($type === 'expense' ? 'Estimated expense' : 'Destination') }}</p>
                <h3>@if($detailUrl)<a href="{{ $detailUrl }}">{{ $item->title }}</a>@else{{ $item->title }}@endif</h3>
                @if($service)<p class="muted">{{ collect([$place?->name, $service->provider?->business_name])->filter()->join(' · ') }}</p>@endif
                @if($service?->service_type === 'restaurant' && $trip->food_preferences)<p class="muted">Confirm your dietary preferences with the provider.</p>@endif
                @if($item->notes)<p class="muted">{{ $item->notes }}</p>@endif
                @if($booking)<p class="trip-schedule-status">{{ str($booking->status)->headline() }}</p>@endif
                @if(isset($availabilityIssues[$item->id]))<p class="trip-schedule-issue">{{ $availabilityIssues[$item->id] }}</p>@endif
                @if($detailUrl)
                    <p><a class="text-link" href="{{ $detailUrl }}#traveler-reviews">@if($service && $service->published_reviews_count)★ {{ number_format((float) $service->published_reviews_avg_rating, 1) }} · {{ $service->published_reviews_count }} {{ Str::plural('review', $service->published_reviews_count) }}@else Traveler reviews @endif</a></p>
                @endif
            </div>
            <div class="trip-schedule-price">
                <strong>{{ $money($item->estimated_cost) }}</strong>
                <small>{{ match($type) { 'destination' => 'Entrance estimate', 'expense' => 'Not charged', default => $booking ? 'Booked service' : 'Bookable' } }}</small>
            </div>
        </div>
        @if($editable)
            <div class="trip-schedule-actions">
                @if($type === 'destination' && $place)
                    <a class="text-link" href="{{ route('marketplace.trip', [$trip, $item]) }}" data-trip-picker-day="{{ $day }}" data-picker-destination="{{ $place->id }}">Browse services here →</a>
                @elseif($service && $place)
                    <a class="text-link" href="{{ $pickerUrl }}" data-trip-picker-day="{{ $day }}" data-picker-destination="{{ $place->id }}" data-picker-action="{{ route('planner.items', [$trip, $item]) }}" data-picker-notes="{{ $item->notes }}">Change service, time or day →</a>
                @endif
                @if($canReorder)
                    <button type="button" class="trip-drag-handle" draggable="true" data-trip-drag="{{ route('planner.move', [$trip, $item]) }}" aria-label="Drag to reorder items at the same time" title="Drag to reorder items at the same time">⠿</button>
                @endif
            </div>
            <details class="trip-item-menu">
                <summary>{{ $type === 'expense' ? 'Edit expense' : 'Item actions' }}</summary>
                @if($canReorder)
                    <form method="POST" action="{{ route('planner.move', [$trip, $item]) }}" data-trip-form>
                        @csrf
                        <button class="btn secondary" name="direction" value="up" @disabled($position === 0)>Move up</button>
                        <button class="btn secondary" name="direction" value="down" @disabled($position === $sameTime->count() - 1)>Move down</button>
                    </form>
                @endif
                @if($type !== 'service')
                    @include('jordan.live.item-form', ['item' => $item])
                @endif
                <form class="trip-stop__remove" method="POST" action="{{ route('planner.remove', [$trip, $item]) }}" data-trip-form data-trip-confirm="Remove {{ $item->title }} from this trip?">
                    @csrf @method('DELETE')
                    <button class="btn danger" type="submit">Remove item</button>
                </form>
            </details>
        @endif
    </article>
</li>
