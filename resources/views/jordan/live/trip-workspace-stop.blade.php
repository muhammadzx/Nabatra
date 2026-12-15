@php
    $service = $item->service;
    $place = $item->destination;
    $booking = $item->bookings->first();
    $image = $service?->media->first()?->image_path ?? $place?->media->first()?->image_path;
    $type = $item->item_type;
    $sameTime = $dayItems->filter(fn ($other) => $other->start_at?->toDateTimeString() === $item->start_at?->toDateTimeString())->values();
    $position = $sameTime->search(fn ($other) => $other->is($item));
    $canReorder = $editable && $sameTime->count() > 1;
    $icon = match ($service?->service_type ?? $type) {
        'destination' => '⌖', 'hotel', 'camp', 'guesthouse' => '▤', 'guide' => '◇',
        'restaurant' => '♨', 'activity' => '✦', default => '≋',
    };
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
                <h3>{{ $item->title }}</h3>
                @if($service)<p class="muted">{{ collect([$place?->name, $service->provider?->business_name])->filter()->join(' · ') }}</p>@endif
                @if($service?->service_type === 'restaurant' && $trip->food_preferences)<p class="muted">Confirm your dietary preferences with the provider.</p>@endif
                @if($item->notes)<p class="muted">{{ $item->notes }}</p>@endif
                @if($item->start_at && $item->end_at && $item->end_at->gt($item->start_at))
                    <p>Ends {{ $item->end_at->format($item->end_at->isSameDay($item->start_at) ? 'H:i' : 'd M, H:i') }}</p>
                @endif
                @if($place && ! $service && $place->description)<p>{{ $place->description }}</p>@endif
                @if($booking)<p class="trip-schedule-status">Booking · {{ str($booking->status)->headline() }}</p>
                @elseif($service)<p class="muted">Planned · awaiting booking</p>@endif
                @if(isset($availabilityIssues[$item->id]))<p class="trip-schedule-issue">{{ $availabilityIssues[$item->id] }}</p>@endif
                @if($service && $service->published_reviews_count)
                    <p>★ {{ number_format((float) $service->published_reviews_avg_rating, 1) }} · {{ $service->published_reviews_count }} {{ Str::plural('review', $service->published_reviews_count) }}</p>
                @endif
            </div>
            <div class="trip-schedule-price">
                <strong>{{ $money($item->estimated_cost) }}</strong>
                <small>{{ match($type) { 'destination' => 'Entrance estimate', 'expense' => 'Not charged', default => $booking ? 'Booked service' : 'Bookable' } }}</small>
            </div>
        </div>
        @if($editable && ! $booking)
            <div class="trip-schedule-actions">
                @if($service && $place)
                    <button type="button" class="btn secondary" data-trip-picker-day="{{ $day }}" data-picker-destination="{{ $place->id }}" data-picker-place-name="{{ $place->name }}" data-picker-action="{{ route('planner.items', [$trip, $item]) }}" data-picker-editing-item="{{ $item->id }}" data-picker-current-service="{{ $service->id }}" data-picker-notes="{{ $item->notes }}">Edit service</button>
                @endif
                @if($canReorder)
                    <button type="button" class="trip-drag-handle" draggable="true" data-trip-drag="{{ route('planner.move', [$trip, $item]) }}" aria-label="Drag to reorder items at the same time" title="Drag to reorder items at the same time">⠿</button>
                    <form method="POST" action="{{ route('planner.move', [$trip, $item]) }}" data-trip-form>
                        @csrf
                        <button class="btn secondary" name="direction" value="up" @disabled($position === 0)>Move up</button>
                        <button class="btn secondary" name="direction" value="down" @disabled($position === $sameTime->count() - 1)>Move down</button>
                    </form>
                @endif
                <form class="trip-stop__remove" method="POST" action="{{ route('planner.remove', [$trip, $item]) }}" data-trip-form data-trip-confirm="Remove {{ $item->title }} from this trip?">
                    @csrf @method('DELETE')
                    <button class="btn secondary" type="submit" aria-label="Remove item"><span class="trip-region-card__remove-icon" aria-hidden="true"></span></button>
                </form>
            </div>
            @if($type !== 'service')
                <details class="trip-item-menu">
                    <summary>{{ $type === 'expense' ? 'Edit expense' : 'Edit destination' }}</summary>
                    @include('jordan.live.item-form', ['item' => $item])
                </details>
            @endif
        @endif
    </article>
</li>
