@extends('jordan.live.page', ['title' => 'Trip planner'])
@section('body', 'inner tourism-theme trip-planner-page')
@section('platform')
<div class="trip-planner-layout">
<header class="trip-planner-banner">
    <h1>Plan your time in Jordan</h1>
    <button class="btn secondary trip-planner-mobile-trips" type="button" data-plan-saved-toggle aria-controls="planner-saved" aria-expanded="false" hidden>Your trips</button>
</header>
<section class="panel trip-planner-editor">
<form method="POST" action="{{ route('planner.store') }}" class="trip-planner-form" data-trip-planner data-plan-errors="{{ json_encode($errors->keys()) }}">@csrf
    @if(request('destination'))<input type="hidden" name="destination" value="{{ request('destination') }}">@endif
    <header class="trip-planner-form__header">
    <h2>Create a trip</h2>
    <fieldset class="trip-planner-mode">
        <legend>Planning mode</legend>
        @php($planningMode = old('planning_type', request('mode') === 'ai' ? 'ai' : 'manual'))
        <div class="trip-planner-mode__options">
            <label><input class="sr-only" type="radio" name="planning_type" value="manual" @checked($planningMode !== 'ai')><span>Manual</span></label>
            <label><input class="sr-only" type="radio" name="planning_type" value="ai" @checked($planningMode === 'ai')><span>AI guided</span></label>
        </div>
    </fieldset>
    </header>
    <div class="trip-planner-progress" data-plan-progress hidden>
        <p data-plan-progress-label aria-live="polite"></p>
        <progress data-plan-meter aria-label="Itinerary planning progress"></progress>
        <ol data-plan-indicators aria-label="Planning steps"></ol>
    </div>
    <div class="trip-planner-content" data-plan-content>
    <section class="stack" data-plan-step="Dates"><h3 tabindex="-1">Dates and travelers</h3>@include('jordan.live.trip-fields', ['wizard' => true])</section>
    <section class="stack" data-plan-step="Budget"><h3 tabindex="-1">Budget and trip type</h3>
        <label>Budget (JOD)<input type="number" name="budget" min="0" max="999999" step=".001" value="{{ old('budget',350) }}"></label>
        <label>Trip type<select name="trip_type"><option value="">Any style</option>@foreach(['road_trip','family_trip','weekend_escape','solo_adventure','cultural_tour'] as $type)<option value="{{ $type }}" @selected(old('trip_type')===$type)>{{ str($type)->headline() }}</option>@endforeach</select></label>
        <label data-guided-preference>Daily pace<select name="planning_pace">
            @foreach(['relaxed' => 'Relaxed · later start and more free time', 'balanced' => 'Balanced', 'full' => 'Full day · earlier start and evening options'] as $pace => $label)
                <option value="{{ $pace }}" @selected(old('planning_pace', 'balanced') === $pace)>{{ $label }}</option>
            @endforeach
        </select></label>
    </section>
    <section class="stack" data-plan-step="Interests"><h3 tabindex="-1">Tourism interests</h3>
        <div class="checks">@foreach(['history','culture','nature','adventure'] as $interest)
            <label><input type="checkbox" name="interests[]" value="{{ $interest }}" @checked(in_array($interest, old('interests',[])))>{{ ucfirst($interest) }}</label>
        @endforeach</div>
    </section>
    <section class="stack" data-plan-step="Stay &amp; food"><h3 tabindex="-1">Accommodation and food</h3>
        <label>Accommodation<select name="accommodation_type">@foreach(['any','hotel','camp','guesthouse'] as $choice)<option value="{{ $choice }}" @selected(old('accommodation_type')===$choice)>{{ ucfirst($choice) }}</option>@endforeach</select></label>
        <label>Food preferences<input name="food_preferences" maxlength="500" value="{{ old('food_preferences') }}"></label>
    </section>
    <section class="stack" data-plan-step="Transport"><h3 tabindex="-1">Transportation and guides</h3>
        <label>Starting location<input name="starting_location" maxlength="100" placeholder="e.g. Amman or Queen Alia Airport" value="{{ old('starting_location') }}"></label>
        <label>Preferred guide language<input name="preferred_language" maxlength="80" value="{{ old('preferred_language','English') }}"></label>
        <div class="checks">
            <label><input type="checkbox" name="needs_guide" value="1" @checked(old('needs_guide'))> Include a guide</label>
            <label><input type="checkbox" name="transportation_required" value="1" @checked(old('transportation_required'))> Include transport estimates</label>
            <label><input type="checkbox" name="guide_with_vehicle" value="1" @checked(old('guide_with_vehicle'))> Prefer a guide with a vehicle</label>
        </div>
    </section>
    <section class="stack" data-plan-step="Review">
        <h3 tabindex="-1">Review your itinerary preferences</h3>
        <p data-plan-summary></p>
        @if(config('services.gemini.key'))
            <p>Click Generate itinerary to send your trip preferences to Google Gemini. Jordan Smart Tourism checks the suggested services against the catalog before saving your draft.</p>
        @else
            <p>Click Generate itinerary to build a draft from your preferences and the local catalog.</p>
        @endif
    </section>
    </div>
    <div class="actions trip-planner-actions">
        <button type="button" class="btn secondary" data-plan-back hidden>Back</button>
        <button type="button" class="btn" data-plan-next hidden>Continue</button>
        <button class="btn" data-plan-submit>Create itinerary</button>
    </div>
</form></section>
<aside class="panel trip-planner-saved" id="planner-saved"><h2 tabindex="-1">Your trips</h2>
    <p data-saved-trips-error role="alert" hidden>Could not load your trips. Try again.</p>
    <div class="trip-planner-saved__page" data-saved-trips-page>
        <div class="trip-planner-saved__list">
            @if($trips->isEmpty())
                <p class="empty">{{ $trips->total() ? 'No trips on this page.' : 'Your trips will appear here.' }}</p>
            @else
                <ul aria-label="Saved trips">
                    @foreach($trips as $entry)
                        <li><a href="{{ route('planner', $entry) }}"><span><strong>{{ $entry->title }}</strong><small>{{ $entry->start_date->format('d M') }} – {{ $entry->end_date->format('d M Y') }}</small></span><span class="badge">{{ str($entry->status)->headline() }}</span></a></li>
                    @endforeach
                </ul>
            @endif
        </div>
        @if($trips->hasPages())
            <nav class="trip-planner-saved__pagination" aria-label="Saved trips pages">
                @if($trips->onFirstPage())
                    <button class="btn secondary" type="button" disabled>Previous</button>
                @else
                    <a class="btn secondary" href="{{ $trips->previousPageUrl() }}" data-saved-trips-link rel="prev">Previous</a>
                @endif
                <span data-saved-trips-status tabindex="-1">Page {{ $trips->currentPage() }} of {{ $trips->lastPage() }}</span>
                @if($trips->hasMorePages())
                    <a class="btn secondary" href="{{ $trips->nextPageUrl() }}" data-saved-trips-link rel="next">Next</a>
                @else
                    <button class="btn secondary" type="button" disabled>Next</button>
                @endif
            </nav>
        @endif
    </div>
</aside></div>
@endsection
