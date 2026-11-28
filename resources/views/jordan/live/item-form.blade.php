<form class="stack" method="POST" action="{{ route('planner.items',[$trip,$item ?? null]) }}" data-trip-form>@csrf
    <div class="fields">
        <label>Title<input name="title" maxlength="150" value="{{ $item->title ?? '' }}" placeholder="Optional when adding a destination"></label>
        <label>Trip day<input type="number" name="day_number" min="1" max="{{ (int) $trip->start_date->diffInDays($trip->end_date)+1 }}" value="{{ $item->day_number ?? 1 }}" required></label>
        <label>Time (optional)<input name="time" type="time" value="{{ $item?->start_at?->format('H:i') }}"></label>
    </div>
    <label>Destination<select name="destination_id"><option value="">None (record an estimate)</option>@foreach($places as $place)<option value="{{ $place->id }}" @selected(isset($item) && $item->destination_id===$place->id)>{{ $place->name }}</option>@endforeach</select></label>
    <label>Informational cost (JOD)<input name="estimated_cost" type="number" min="0" step=".001" value="{{ $item->estimated_cost ?? '' }}"></label>
    <label>Notes<input name="notes" maxlength="500" value="{{ $item->notes ?? '' }}"></label>
    <div><button class="btn">{{ isset($item) ? 'Save item' : 'Add item' }}</button></div>
</form>
