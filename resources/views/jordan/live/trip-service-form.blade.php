@php
    ['trip' => $selectedTrip, 'stop' => $selectedStop, 'replacement' => $replacement] = $tripSelection;
    $selected = (string) old('service_id') === (string) $service->id;
    $sameService = $replacement?->service_id === $service->id;
    $resources = ($service->booking_type === 'full_day' ? $service->provider->resources->where('resource_type', 'vehicle') : $service->resources)->where('status', 'active');
@endphp
<details class="trip-service-choice" @if($selected) open @endif>
    <summary class="text-link">{{ $replacement ? 'Select replacement' : 'Select service' }}</summary>
    <form class="stack" method="POST" action="{{ route('planner.items', [$selectedTrip, $replacement]) }}">
        @csrf
        <input type="hidden" name="stop_id" value="{{ $selectedStop->id }}">
        <input type="hidden" name="service_id" value="{{ $service->id }}">
        <label>Time<input name="time" type="time" value="{{ $selected ? old('time') : ($replacement?->start_at?->format('H:i') ?? '10:00') }}" required></label>
        @if($resources->isNotEmpty())
            <label>Resource<select name="resource_id" @required($service->booking_type === 'resource')>
                <option value="">Select a resource</option>
                @foreach($resources as $resource)
                    <option value="{{ $resource->id }}" @selected((string) ($selected ? old('resource_id') : ($sameService ? $replacement->resource_id : '')) === (string) $resource->id)>{{ $resource->name }}</option>
                @endforeach
            </select></label>
        @endif
        @if($service->pricing_type === 'night')
            <label>Nights<input name="quantity" type="number" min="1" max="30" value="{{ $selected ? old('quantity', 1) : ($sameService && $replacement->start_at && $replacement->end_at ? max(1, (int) $replacement->start_at->copy()->startOfDay()->diffInDays($replacement->end_at->copy()->startOfDay())) : 1) }}" required></label>
        @endif
        <label>Notes<input name="notes" maxlength="500" value="{{ $selected ? old('notes') : $replacement?->notes }}"></label>
        <button class="btn">{{ $replacement ? 'Replace in trip' : 'Add to trip' }}</button>
    </form>
</details>
