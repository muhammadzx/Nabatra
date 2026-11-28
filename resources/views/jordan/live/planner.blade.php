@extends('jordan.live.page', ['title' => 'Trip planner'])
@section('platform')
@include('jordan.live.banner', ['heading' => 'Plan your time in Jordan', 'eyebrow' => 'Your journey', 'scene' => 'trips', 'summary' => 'Build a manual trip or generate a suggested route from the catalog. Guest plans carry over after sign-in.'])
<div class="trip-planner-layout">
<section class="panel"><h2>Create a trip</h2>
<form method="POST" action="{{ route('planner.store') }}" class="trip-planner-form" data-trip-planner>@csrf
    @if(request('destination'))<input type="hidden" name="destination" value="{{ request('destination') }}">@endif
    <label class="trip-planner-mode">Planning mode<select name="planning_type"><option value="manual">Manual planner</option><option value="ai" @selected(old('planning_type') === 'ai')>Guided itinerary</option></select></label>
    <p class="kicker" data-plan-progress hidden></p>
    <section class="stack" data-plan-step><h3 tabindex="-1">Dates and travelers</h3>@include('jordan.live.trip-fields', ['wizard' => true])</section>
    <section class="stack" data-plan-step><h3 tabindex="-1">Budget and trip type</h3>
        <label>Budget (JOD)<input type="number" name="budget" min="0" max="999999" step=".001" value="{{ old('budget',350) }}"></label>
        <label>Trip type<select name="trip_type"><option value="">Any style</option>@foreach(['road_trip','family_trip','weekend_escape','solo_adventure','cultural_tour'] as $type)<option value="{{ $type }}" @selected(old('trip_type')===$type)>{{ str($type)->headline() }}</option>@endforeach</select></label>
    </section>
    <section class="stack" data-plan-step><h3 tabindex="-1">Tourism interests</h3>
        <div class="checks">@foreach(['history','culture','nature','adventure'] as $interest)
            <label><input type="checkbox" name="interests[]" value="{{ $interest }}" @checked(in_array($interest, old('interests',[])))>{{ ucfirst($interest) }}</label>
        @endforeach</div>
    </section>
    <section class="stack" data-plan-step><h3 tabindex="-1">Accommodation and food</h3>
        <label>Accommodation<select name="accommodation_type">@foreach(['any','hotel','camp','guesthouse'] as $choice)<option value="{{ $choice }}" @selected(old('accommodation_type')===$choice)>{{ ucfirst($choice) }}</option>@endforeach</select></label>
        <label>Food preferences<input name="food_preferences" maxlength="500" value="{{ old('food_preferences') }}"></label>
    </section>
    <section class="stack" data-plan-step><h3 tabindex="-1">Transportation and guides</h3>
        <label>Starting location<input name="starting_location" maxlength="100" value="{{ old('starting_location') }}"></label>
        <div class="checks">
            <label><input type="checkbox" name="needs_guide" value="1" @checked(old('needs_guide'))> Include a guide</label>
            <label><input type="checkbox" name="transportation_required" value="1" @checked(old('transportation_required'))> Include transport estimates</label>
        </div>
    </section>
    <section class="stack" data-plan-step><h3 tabindex="-1">Guide language and vehicle</h3>
        <label>Preferred guide language<input name="preferred_language" maxlength="80" value="{{ old('preferred_language','English') }}"></label>
        <div class="checks"><label><input type="checkbox" name="guide_with_vehicle" value="1" @checked(old('guide_with_vehicle'))> Prefer a guide with a vehicle</label></div>
    </section>
    <section class="stack" data-plan-step><h3 tabindex="-1">Review preferences</h3><p data-plan-summary></p></section>
    <section class="stack" data-plan-step>
        <h3 tabindex="-1">Generate your itinerary</h3>
        @if(config('services.gemini.key'))
            <p>Click Generate itinerary to send your trip preferences to Google Gemini. Jordan Smart Tourism checks the suggested services against the catalog before saving your draft.</p>
        @else
            <p>Click Generate itinerary to build a draft from your preferences and the local catalog.</p>
        @endif
    </section>
    <div class="actions">
        <button type="button" class="btn secondary" data-plan-back hidden>Back</button>
        <button type="button" class="btn" data-plan-next hidden>Continue</button>
        <button class="btn" data-plan-submit>Create itinerary</button>
    </div>
</form></section>
<aside class="panel trip-planner-saved"><h2>Your trips</h2>
    @if($trips->isEmpty())
        <p class="empty">Your trips will appear here.</p>
    @else
        <ul>
            @foreach($trips as $entry)
                <li><a href="{{ route('planner', $entry) }}"><span>{{ $entry->title }}</span><span class="badge">{{ str($entry->status)->headline() }}</span></a></li>
            @endforeach
        </ul>
    @endif
</aside></div>
@endsection
