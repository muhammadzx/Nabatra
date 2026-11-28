<label>Trip name<input name="title" value="{{ old('title', $trip->title ?? 'My Jordan journey') }}" maxlength="100" required></label>
<div class="fields">
    <label>Arrival<input type="date" name="start_date" value="{{ old('start_date', isset($trip) ? $trip->start_date->toDateString() : now()->addDay()->toDateString()) }}" required></label>
    <label>Departure<input type="date" name="end_date" value="{{ old('end_date', isset($trip) ? $trip->end_date->toDateString() : now()->addDays(3)->toDateString()) }}" required></label>
    <label>Travelers<input type="number" name="travelers_count" min="1" max="20" value="{{ old('travelers_count', $trip->travelers_count ?? 2) }}" required></label>
    @unless($wizard ?? false)<label>Budget (JOD)<input type="number" name="budget" min="0" max="999999" step=".001" value="{{ old('budget', $trip->budget ?? 350) }}"></label>@endunless
</div>
