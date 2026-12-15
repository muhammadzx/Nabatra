<noscript>
    <section class="panel trip-journal-add" id="add-trip-stop">
        <h2>Add a place or expense</h2>
        @include('jordan.live.item-form', ['item' => null])
    </section>
</noscript>

<dialog id="trip-picker" class="trip-picker" aria-labelledby="trip-picker-title" data-action="{{ route('planner.items', $trip) }}">
    <div class="trip-picker__header">
        <h2 id="trip-picker-title">Add to trip</h2>
        <button type="button" class="btn secondary" data-picker-close aria-label="Close">×</button>
    </div>
    <p data-trip-picker-feedback role="alert" hidden></p>
    <label class="trip-picker__day" data-picker-day-label>Trip day
        <select data-picker-day>
            @for($day = 1; $day <= $days; $day++)
                <option value="{{ $day }}">Day {{ $day }} · {{ $trip->start_date->copy()->addDays($day - 1)->format('d M') }}</option>
            @endfor
        </select>
    </label>
    <p class="muted" data-picker-location aria-live="polite"></p>
    <div class="trip-picker__tabs trip-picker-categories" aria-label="Item type" data-picker-tabs>
        @foreach([
            ['places', '', '⌖', 'Destination', 'Add a place to visit'],
            ['services', '', '✦', 'All services', 'Browse bookable experiences'],
            ['services', 'hotel,camp,guesthouse', '▤', 'Accommodation', 'Find hotels, camps and guesthouses'],
            ['services', 'guide', '◇', 'Tour guide', 'Explore with a local guide'],
            ['services', 'restaurant', '♨', 'Restaurant', 'Add a meal reservation'],
            ['services', 'activity', '✦', 'Activity', 'Find tours and activities'],
            ['expense', '', '≋', 'Custom expense', 'Record a cost or note'],
        ] as [$tab, $kind, $icon, $label, $hint])
            <button type="button" class="btn secondary" data-picker-tab="{{ $tab }}" data-picker-kind="{{ $kind }}"
                aria-pressed="{{ $tab === 'places' ? 'true' : 'false' }}">
                <span aria-hidden="true">{{ $icon }}</span><span><strong>{{ $label }}</strong><small>{{ $hint }}</small></span>
            </button>
        @endforeach
    </div>
    <label data-picker-search-label>Search places or services<input type="search" data-picker-search></label>
    <p data-picker-no-results class="muted" hidden>No matches for this selection.</p>
    <div data-picker-panel="places" class="trip-picker__cards">
        @foreach($places as $place)
            <article class="listing" data-picker-card data-destination="{{ $place->id }}" data-governorate="{{ $place->governorate }}" data-search="{{ $place->name.' '.$place->governorate }}">
                <img src="{{ asset($place->media->first()?->image_path ?? 'jordan/assets/terrain.webp') }}" alt="" loading="lazy">
                <div class="content">
                    <h3>{{ $place->name }}</h3>
                    <p>{{ $place->governorate }}</p>
                    <form method="POST" action="{{ route('planner.items', $trip) }}" data-trip-form>
                        @csrf
                        <input type="hidden" name="day_number" data-picker-day-input value="1">
                        <input type="hidden" name="destination_id" value="{{ $place->id }}">
                        <input type="hidden" name="governorate" data-picker-governorate-input>
                        <label>Visit time (optional)<input type="time" name="time"></label>
                        <button class="btn">Add place</button>
                    </form>
                </div>
            </article>
        @endforeach
    </div>
    <div data-picker-panel="services" class="trip-picker__cards" hidden>
        @foreach($tripServices as $service)
            <article class="listing" data-picker-card data-search="{{ $service->name.' '.$service->destination->name.' '.$service->destination->governorate.' '.$service->service_type }}" data-destination="{{ $service->destination_id }}" data-governorate="{{ $service->destination->governorate }}" data-service-kind="{{ $service->service_type }}">
                <img src="{{ asset($service->media->first()?->image_path ?? $service->destination->media->first()?->image_path ?? 'jordan/assets/terrain.webp') }}" alt="" loading="lazy">
                <div class="content">
                    <h3>{{ $service->name }}</h3>
                    <p>{{ $service->destination->name }} · {{ str($service->service_type)->headline() }}</p>
                    <button class="btn secondary" type="button" data-picker-service="{{ $service->id }}" data-service-name="{{ $service->name }}"
                        data-place-name="{{ $service->destination->name }}" data-place-fee="{{ (float) $service->destination->entry_fee * $trip->travelers_count }}"
                        data-night="{{ (int) ($service->pricing_type === 'night') }}"
                        data-options-url="{{ route('planner.service-options', [$trip, $service]) }}">See available options</button>
                </div>
            </article>
        @endforeach
    </div>
    <section data-picker-options-panel hidden>
        <button type="button" class="btn secondary" data-picker-options-back>← Services</button>
        <h3 class="trip-availability__title" data-picker-service-title></h3>
        <section class="trip-availability__days" aria-label="Trip days" data-picker-service-days>
            <label data-picker-day-search-label>Find a day
                <input type="search" data-picker-day-search placeholder="Day 2, Friday, or 28 Nov">
            </label>
            <div class="trip-availability__day-strip" aria-label="Choose a day">
                @for($day = 1; $day <= $days; $day++)
                    @php
                        $pickerDate = $trip->start_date->copy()->addDays($day - 1);
                    @endphp
                    <button type="button" data-picker-date="{{ $day }}" aria-pressed="false"
                        data-day-search="Day {{ $day }} {{ $pickerDate->format('l d F, d M, Y-m-d') }}">
                        <span>Day {{ $day }} · {{ $pickerDate->format('D') }}</span>
                        <strong>{{ $pickerDate->format('d M') }}</strong>
                    </button>
                @endfor
            </div>
            <p class="muted" data-picker-no-days hidden>No trip days match your search.</p>
        </section>
        <form method="POST" class="stack trip-picker__selection" action="{{ route('planner.items', $trip) }}">
            @csrf
            <input type="hidden" name="day_number" data-picker-day-input value="1">
            <input type="hidden" name="service_id">
            <input type="hidden" name="governorate" data-picker-governorate-input>
            <input type="hidden" name="time">
            <input type="hidden" name="resource_id">
            <input type="hidden" name="add_destination" value="0">
            <label data-picker-nights hidden>Nights<input name="quantity" type="number" value="1" min="1" max="30"></label>
            <div class="trip-availability__filters">
                <label>Find a start time<input type="search" inputmode="numeric" placeholder="e.g. 11:30" data-picker-time-search></label>
                <label>Time of day
                    <select data-picker-period>
                        <option value="">Any time</option>
                        <option value="morning">Morning · before 12:00</option>
                        <option value="afternoon">Afternoon · 12:00–16:59</option>
                        <option value="evening">Evening · from 17:00</option>
                    </select>
                </label>
            </div>
            <p data-picker-options-status role="status"></p>
            <p data-picker-save-error role="alert" class="error-msg" hidden></p>
            <div data-picker-options class="trip-picker__options" aria-label="Available times and resources"></div>
            <button type="button" class="btn secondary trip-availability__more" data-picker-more hidden>Show more times</button>
            <label>Notes<input name="notes" maxlength="500"></label>
            <p class="muted" data-picker-place-note hidden></p>
            <div class="trip-availability__confirm">
                <p data-picker-price>Select a time to continue</p>
                <button class="btn" type="submit" data-picker-submit disabled>Add service</button>
            </div>
        </form>
    </section>
    <div data-picker-panel="expense" hidden>
        <p class="muted">Record a personal cost or note for this day.</p>
        <form method="POST" class="stack trip-picker__selection" action="{{ route('planner.items', $trip) }}" data-trip-form>
            @csrf
            <input type="hidden" name="day_number" data-picker-day-input value="1">
            <label>Title<input name="title" maxlength="150" required></label>
            <label>Estimated cost (JOD)<input name="estimated_cost" type="number" min="0" max="999999" step=".001"></label>
            <label>Notes<input name="notes" maxlength="500"></label>
            <button class="btn">Add to day</button>
        </form>
    </div>
</dialog>

@push('scripts')
    <script type="module" src="{{ asset('jordan/trip-picker.js') }}?v={{ filemtime(public_path('jordan/trip-picker.js')) }}"></script>
@endpush

@php
    $pickerStops = $trip->items->where('item_type', 'destination')->groupBy('day_number')
        ->map(fn ($stops) => $stops->pluck('destination_id')->values());
@endphp
<script type="application/json" id="trip-picker-stops">@json($pickerStops)</script>
