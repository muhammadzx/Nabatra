<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use App\Models\TripItem;
use App\Models\Booking;
use App\Models\Destination;
use App\Services\AvailabilityCalendar;
use App\Services\Catalog;
use App\Services\GeminiTripPlanner;
use App\Services\TripTravelTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TripController extends Controller
{
    public function index(Request $request, AvailabilityCalendar $calendar, ?Trip $trip = null)
    {
        if (! $trip) {
            $trips = $request->user()?->trips() ?? Trip::whereNull('user_id')
                ->whereIn('guest_token', collect($request->session()->get('trip_tokens', []))->map(fn ($token) => hash('sha256', $token)));

            return view('jordan.live.planner', [
                'trips' => $trips->latest()->orderByDesc('id')->paginate(5, pageName: 'trips_page')->withQueryString(),
            ]);
        }
        $this->authorizeTrip($request, $trip);

        $trip->load([
                'items' => fn ($query) => $query->orderBy('day_number')->orderBy('sort_order')->with([
                    'destination.media' => Catalog::publicMedia(...),
                    'service.media' => Catalog::publicMedia(...),
                    'service' => fn ($services) => $services->with('provider')->withAvg('publishedReviews', 'rating')->withCount('publishedReviews'),
                    'bookings' => fn ($bookings) => $bookings->where('record_type', 'booking')->latest('id'),
                ]),
                'interests',
        ]);
        $availabilityIssues = [];
        if ($trip->status !== 'booked') {
            foreach ($trip->items->whereNotNull('service_id') as $item) {
                if (! $item->start_at || ! $item->service) {
                    $availabilityIssues[$item->id] = 'Choose a valid service and time.';

                    continue;
                }
                try {
                    $calendar->quote($item->service, [
                        'start_at' => $item->start_at, 'participants_count' => $trip->travelers_count,
                        'resource_id' => $item->resource_id,
                        'quantity' => max(1, (int) $item->start_at->copy()->startOfDay()->diffInDays($item->end_at?->copy()->startOfDay() ?? $item->start_at)),
                    ]);
                    if ($item->end_at && $this->travelConflictCheck($trip, $item->day_number, $item->destination, $item->id)(
                        $item->start_at, $item->service->pricing_type === 'night' ? $item->start_at->copy()->addMinutes(30) : $item->end_at,
                    )) {
                        $availabilityIssues[$item->id] = 'This time conflicts with another destination or does not leave enough travel time.';
                    }
                } catch (ValidationException $exception) {
                    $availabilityIssues[$item->id] = $exception->getMessage();
                }
            }
        }

        return view('jordan.live.trip', [
            'trip' => $trip,
            'availabilityIssues' => $availabilityIssues,
            'places' => Catalog::destinations()->orderBy('name')->get(),
            'tripServices' => $trip->status === 'booked' ? collect() : Catalog::services()->whereNotNull('destination_id')
                ->whereHas('destination', fn ($query) => $query->where('is_active', true)->where('is_deleted', false)
                    ->whereHas('category', fn ($category) => $category->where('is_active', true)->where('is_deleted', false)))
                ->orderBy('name')->get(),
        ]);
    }

    public function serviceOptions(Request $request, Trip $trip, int $service, AvailabilityCalendar $calendar, ?int $editingItem = null)
    {
        $this->authorizeTrip($request, $trip);
        abort_if($trip->status === 'booked', 409);
        $days = (int) $trip->start_date->diffInDays($trip->end_date) + 1;
        $data = $request->validate([
            'day_number' => 'required|integer|between:1,'.$days,
            'quantity' => 'nullable|integer|between:1,30',
            'include_unavailable' => 'nullable|boolean',
            'editing_item' => 'nullable|integer',
        ]);
        $service = Catalog::services()->whereNotNull('destination_id')->with(['resources', 'provider.resources', 'provider.user'])->findOrFail($service);
        $date = CarbonImmutable::instance($trip->start_date)->addDays($data['day_number'] - 1);
        $editingItem ??= $data['editing_item'] ?? null;
        $editing = $editingItem ? $trip->items()->where('item_type', 'service')->findOrFail($editingItem) : null;
        abort_if($editing && $editing->destination_id !== $service->destination_id, 404);
        $includeUnavailable = (bool) ($data['include_unavailable'] ?? false);
        $options = $calendar->tripOptions($service, $date, $trip->travelers_count, $data['quantity'] ?? 1,
            CarbonImmutable::instance($trip->end_date), includeUnavailable: $includeUnavailable);
        $busy = $this->busyTimes($trip, $date, $editing?->id, $service->pricing_type === 'night');
        $hasTravelConflict = $this->travelConflictCheck($trip, (int) $data['day_number'], $service->destination, $editing?->id);
        foreach ($options as &$option) {
            $start = CarbonImmutable::parse($option['start_at']);
            $end = CarbonImmutable::parse($option['end_at']);
            if (($option['available'] ?? true) && ($this->overlaps($busy, $start, $end)
                || $hasTravelConflict($start, $service->pricing_type === 'night' ? $start->addMinutes(30) : $end))) {
                $option['available'] = false;
                $option['reason'] = 'Conflicts with your itinerary or travel time';
            }
        }
        unset($option);

        return response()->json([
            'options' => $includeUnavailable ? $options : array_values(array_filter($options, fn ($option) => $option['available'] ?? true)),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, AvailabilityCalendar $calendar, GeminiTripPlanner $gemini)
    {
        abort_if($request->user() && $request->user()->role !== 'tourist', 403);
        $data = $request->validate($this->rules() + [
            'planning_type' => 'required|in:manual,ai',
            'planning_pace' => 'nullable|in:relaxed,balanced,full',
            'trip_type' => 'nullable|in:road_trip,family_trip,weekend_escape,solo_adventure,cultural_tour',
            'starting_location' => 'nullable|string|max:100', 'interests' => 'nullable|array|max:4',
            'interests.*' => 'in:history,nature,adventure,culture|distinct',
            'accommodation_type' => 'nullable|in:any,hotel,camp,guesthouse',
            'food_preferences' => 'nullable|string|max:500', 'preferred_language' => 'nullable|string|max:80',
            'needs_guide' => 'nullable|boolean', 'guide_with_vehicle' => 'nullable|boolean', 'transportation_required' => 'nullable|boolean',
            'destination' => 'nullable|integer',
        ]);
        $data['planning_pace'] = $data['planning_pace'] ?? 'balanced';
        $this->checkLength($data);
        $places = collect();
        $services = collect();
        $suggestions = [];
        if ($data['planning_type'] === 'ai') {
            $places = Catalog::destinations()->orderBy('id')->get();
            $services = Catalog::services()->with(['resources', 'provider.languages', 'provider.resources', 'provider.user'])
                ->orderBy('price')->get();
            $preferences = collect($data)->only([
                'start_date', 'end_date', 'travelers_count', 'budget', 'trip_type', 'interests', 'planning_pace', 'destination',
                'needs_guide', 'guide_with_vehicle', 'preferred_language', 'accommodation_type', 'transportation_required',
                'starting_location', 'food_preferences',
            ])->all();
            $preferences['days'] = (int) CarbonImmutable::parse($data['start_date'])->diffInDays($data['end_date']) + 1;
            $suggestions = $gemini->suggest($preferences, $places, $services);
        }
        $token = $request->user() ? null : Str::random(64);
        $trip = DB::transaction(function () use ($request, $data, $token, $calendar, $places, $services, $suggestions) {
            $trip = Trip::create(collect($data)->except(['interests', 'destination'])->all() + [
                'user_id' => $request->user()?->id, 'guest_token' => $token ? hash('sha256', $token) : null, 'status' => 'draft',
            ]);
            foreach ($data['interests'] ?? [] as $interest) {
                $trip->interests()->create(['interest' => $interest]);
            }
            if ($data['planning_type'] === 'ai') {
                $this->generate($trip, $data['interests'] ?? [], $calendar, $places, $services, $suggestions, $data['destination'] ?? null);
            } elseif (isset($data['destination'])) {
                $place = Catalog::destinations()->findOrFail($data['destination']);
                $trip->items()->create([
                    'destination_id' => $place->id, 'title' => $place->name, 'day_number' => 1, 'item_type' => 'destination',
                    'estimated_cost' => (float) $place->entry_fee * $trip->travelers_count,
                    'start_at' => $trip->start_date->copy()->setHour(10), 'notes' => $place->famous_for,
                ]);
            }

            return $trip;
        });

        if ($token) {
            $request->session()->put('trip_tokens.'.$trip->id, $token);
        }

        $response = redirect()->route('planner', $trip);
        if ($data['planning_type'] === 'ai') {
            $response->with('message', $suggestions ? 'Gemini suggested this itinerary. Service options were checked against the catalog.'
                : 'Your itinerary was generated using local planning rules.');
        }

        return $response;
    }

    public function update(Request $request, Trip $trip, AvailabilityCalendar $calendar)
    {
        $this->authorizeTrip($request, $trip);
        $data = $request->validate($this->rules());
        $this->checkLength($data);
        DB::transaction(function () use ($trip, $data, $calendar) {
            $locked = $this->editable($trip);
            $start = CarbonImmutable::parse($data['start_date']);
            $end = CarbonImmutable::parse($data['end_date']);
            $shift = (int) $locked->start_date->diffInDays($start);
            foreach ($locked->items()->get() as $item) {
                $newStart = $item->start_at?->copy()->addDays($shift);
                $newEnd = $item->end_at?->copy()->addDays($shift);
                if ($item->day_number > (int) $start->diffInDays($end) + 1 || ($newEnd && $newEnd->toDateString() > $end->toDateString())) {
                    throw ValidationException::withMessages(['end_date' => 'Move or remove itinerary items outside the new dates.']);
                }
                $changes = ['start_at' => $newStart, 'end_at' => $newEnd];
                if ($item->service_id && ($shift || (int) $data['travelers_count'] !== $locked->travelers_count)) {
                    if (! $newStart || ! $item->service) {
                        throw ValidationException::withMessages(['trip' => 'Choose a valid time for each service before changing the trip.']);
                    }
                    $quote = $calendar->quote($item->service, [
                        'start_at' => $newStart, 'participants_count' => $data['travelers_count'], 'resource_id' => $item->resource_id,
                        'quantity' => max(1, (int) $newStart->copy()->startOfDay()->diffInDays($newEnd?->copy()->startOfDay() ?? $newStart)),
                    ]);
                    $changes['estimated_cost'] = $quote['total_price'];
                }
                $item->update($changes);
            }
            $locked->update($data + ['status' => 'saved']);
        }, 3);

        return back()->with('message', 'Trip saved.');
    }

    public function item(Request $request, Trip $trip, AvailabilityCalendar $calendar, ?TripItem $item = null)
    {
        $this->authorizeTrip($request, $trip);
        $data = $request->validate([
            'title' => 'required_without_all:service_id,destination_id|nullable|string|max:150',
            'day_number' => 'required_without:stop_id|nullable|integer|between:1,14',
            'time' => 'required_with:service_id|nullable|date_format:H:i', 'service_id' => 'nullable|integer', 'destination_id' => 'nullable|integer',
            'resource_id' => 'nullable|integer', 'quantity' => 'nullable|integer|between:1,30',
            'estimated_cost' => 'nullable|numeric|between:0,999999', 'notes' => 'nullable|string|max:500',
            'stop_id' => 'nullable|integer',
            'add_destination' => 'nullable|boolean',
            'governorate' => 'nullable|string|max:120',
        ]);
        $day = DB::transaction(function () use ($trip, $item, $data, $calendar) {
            $locked = $this->editable($trip);
            $existing = $item ? $locked->items()->findOrFail($item->id) : null;
            if ($existing?->item_type === 'service' && empty($data['service_id'])) {
                throw ValidationException::withMessages(['service_id' => 'Select a replacement from the service catalog.']);
            }
            $stop = ! empty($data['service_id']) && ! empty($data['stop_id'])
                ? $locked->items()->where('item_type', 'destination')->whereNotNull('destination_id')->findOrFail($data['stop_id'])
                : null;
            $day = $stop?->day_number ?? (int) $data['day_number'];
            $date = $locked->start_date->copy()->addDays($day - 1);
            if ($date->toDateString() > $locked->end_date->toDateString()) {
                throw ValidationException::withMessages(['day_number' => 'Choose a day within your trip.']);
            }
            $start = isset($data['time']) ? $date->copy()->setTimeFromTimeString($data['time']) : null;
            $record = [
                'title' => $data['title'] ?? '', 'notes' => $data['notes'] ?? null, 'day_number' => $day,
                'item_type' => 'expense', 'start_at' => $start, 'end_at' => $start,
                'estimated_cost' => $data['estimated_cost'] ?? 0, 'destination_id' => null, 'service_id' => null, 'resource_id' => null,
            ];
            if (! empty($data['service_id'])) {
                $service = Catalog::services()->findOrFail($data['service_id']);
                if (! empty($data['governorate']) && $service->destination?->governorate !== $data['governorate']) {
                    throw ValidationException::withMessages(['service_id' => 'Choose a service within this governorate.']);
                }
                if ($existing && ($existing->item_type !== 'service' || $existing->destination_id !== $service->destination_id)) {
                    throw ValidationException::withMessages(['service_id' => 'Choose a service for the same destination as the original item.']);
                }
                if ($stop && $service->destination_id !== $stop->destination_id) {
                    throw ValidationException::withMessages(['service_id' => 'This service is offered at a different destination.']);
                }
                $hasPlace = $service->destination_id && ($stop || $locked->items()->where('item_type', 'destination')
                    ->where('day_number', $day)->where('destination_id', $service->destination_id)->exists());
                if (! $hasPlace && (empty($data['add_destination']) || ! $service->destination_id)) {
                    throw ValidationException::withMessages(['service_id' => 'Add the linked destination to this day before adding the service.']);
                }
                $quote = $calendar->quote($service, $data + ['start_at' => $start, 'participants_count' => $locked->travelers_count]);
                $types = match ($service->service_type) {
                    'guide' => ['guide'],
                    'hotel', 'camp', 'guesthouse' => ['hotel', 'camp', 'guesthouse'],
                    default => [],
                };
                if ($types && $locked->items()->where('day_number', $day)
                    ->when($existing, fn ($items) => $items->whereKeyNot($existing->id))
                    ->whereHas('service', fn ($services) => $services->whereIn('service_type', $types))->exists()) {
                    throw ValidationException::withMessages(['service_id' => $service->service_type === 'guide'
                        ? 'This day already has a guide. Edit the existing guide to change it.'
                        : 'This day already has accommodation. Edit the existing stay to change it.']);
                }
                if ($this->overlaps(
                    $this->busyTimes($locked, CarbonImmutable::instance($date), $existing?->id, $service->pricing_type === 'night'),
                    $quote['start_at'], $quote['end_at'],
                )) {
                    throw ValidationException::withMessages(['time' => 'This time overlaps a scheduled or booked service. Choose a different time.']);
                }
                if ($quote['end_at']->toDateString() > $locked->end_date->toDateString()) {
                    throw ValidationException::withMessages(['day_number' => 'The selected experience ends after the trip.']);
                }
                if ($this->travelConflictCheck($locked, $day, $service->destination, $existing?->id)(
                    $quote['start_at'], $service->pricing_type === 'night' ? $quote['start_at']->addMinutes(30) : $quote['end_at'],
                )) {
                    throw ValidationException::withMessages(['time' => 'Choose a time that allows for the visit and travel between destinations.']);
                }
                if (! $hasPlace) {
                    $place = Catalog::destinations()->findOrFail($service->destination_id);
                    $locked->items()->create([
                        'title' => $place->name, 'destination_id' => $place->id, 'day_number' => $day,
                        'item_type' => 'destination', 'estimated_cost' => (float) $place->entry_fee * $locked->travelers_count,
                        'sort_order' => (int) $locked->items()->max('sort_order') + 1,
                    ]);
                }
                $record = array_replace($record, [
                    'title' => $service->name, 'destination_id' => $service->destination_id, 'service_id' => $service->id,
                    'resource_id' => $quote['resource_id'], 'item_type' => 'service', 'end_at' => $quote['end_at'],
                    'estimated_cost' => $quote['total_price'],
                ]);
            } elseif (! empty($data['destination_id'])) {
                $place = Catalog::destinations()->findOrFail($data['destination_id']);
                if (! empty($data['governorate']) && $place->governorate !== $data['governorate']) {
                    throw ValidationException::withMessages(['destination_id' => 'Choose a place within this governorate.']);
                }
                if ($locked->items()->where('day_number', $day)->where('destination_id', $place->id)
                    ->where('item_type', 'destination')->when($existing, fn ($items) => $items->whereKeyNot($existing->id))->exists()) {
                    throw ValidationException::withMessages(['destination_id' => 'This destination already has a stop on this day.']);
                }
                $record['title'] = $data['title'] ?? $place->name;
                $record['destination_id'] = $place->id;
                $record['item_type'] = 'destination';
                $record['estimated_cost'] = $data['estimated_cost'] ?? (float) $place->entry_fee * $locked->travelers_count;
                if ($start) {
                    $duration = $existing?->start_at && $existing?->end_at
                        ? max(0, (int) $existing->start_at->diffInMinutes($existing->end_at)) : 0;
                    $record['end_at'] = $start->copy()->addMinutes($duration);
                    if ($this->travelConflictCheck($locked, $day, $place, $existing?->id)($start, $record['end_at'])) {
                        throw ValidationException::withMessages(['time' => 'Choose a time that allows for the visit and travel between destinations.']);
                    }
                }
            }
            if ($existing) {
                if ($existing->item_type === 'destination' && ($existing->day_number !== $day || $existing->destination_id !== $record['destination_id'])) {
                    $this->ensureStopCanChange($locked, $existing);
                }
                $existing->update($record);
            } else {
                $locked->items()->create($record + ['sort_order' => (int) $locked->items()->max('sort_order') + 1]);
            }

            return $day;
        }, 3);

        $target = route('planner', $trip).'#trip-day-'.$day;
        if ($request->expectsJson()) {
            $request->session()->flash('message', 'Itinerary updated.');

            return response()->json(['redirect' => $target]);
        }

        return redirect($target)->with('message', 'Itinerary updated.');
    }

    public function remove(Request $request, Trip $trip, TripItem $item)
    {
        $this->authorizeTrip($request, $trip);
        DB::transaction(function () use ($trip, $item) {
            $locked = $this->editable($trip);
            $existing = $locked->items()->findOrFail($item->id);
            if ($existing->item_type === 'destination') {
                $this->ensureStopCanChange($locked, $existing);
            }
            $existing->delete();
        });

        return back()->with('message', 'Item removed.');
    }

    public function removeRegion(Request $request, Trip $trip, TripItem $item)
    {
        $this->authorizeTrip($request, $trip);
        $day = DB::transaction(function () use ($trip, $item) {
            $locked = $this->editable($trip);
            $anchor = $locked->items()->whereNotNull('destination_id')->findOrFail($item->id);
            $items = $locked->items()->where('day_number', $anchor->day_number)
                ->whereHas('destination', fn ($places) => $places->where('governorate', $anchor->destination->governorate));
            if ((clone $items)->whereHas('bookings')->exists()) {
                throw ValidationException::withMessages(['governorate' => 'This governorate contains a booking and cannot be removed.']);
            }
            $items->delete();

            return $anchor->day_number;
        }, 3);
        $target = route('planner', $trip).'#trip-day-'.$day;

        return $request->expectsJson() ? response()->json(['redirect' => $target]) : redirect($target);
    }

    public function move(Request $request, Trip $trip, TripItem $item)
    {
        $this->authorizeTrip($request, $trip);
        $data = $request->validate(['direction' => 'required_without:target|in:up,down', 'target' => 'nullable|integer']);
        DB::transaction(function () use ($trip, $item, $data) {
            $locked = $this->editable($trip);
            $current = $locked->items()->findOrFail($item->id);
            $rows = $locked->items()->where('day_number', $current->day_number)->where('destination_id', $current->destination_id)
                ->where('start_at', $current->start_at)
                ->orderBy('sort_order')->orderBy('id')->get();
            $index = $rows->search(fn ($row) => $row->is($current));
            $neighbor = isset($data['target']) ? $rows->search(fn ($row) => $row->id === (int) $data['target'])
                : $index + ($data['direction'] === 'up' ? -1 : 1);
            if ($neighbor === false || ! $rows->has($neighbor)) {
                throw ValidationException::withMessages(['direction' => 'Only stops at the same time can be reordered. Change the scheduled time to move a stop earlier or later.']);
            }
            $reordered = $rows->all();
            array_splice($reordered, $index, 1);
            array_splice($reordered, $neighbor, 0, [$current]);
            $base = (int) $locked->items()->max('sort_order');
            foreach ($reordered as $position => $row) {
                $row->update(['sort_order' => $base + $position + 1]);
            }
        });

        return back();
    }

    private function generate(Trip $trip, array $interests, AvailabilityCalendar $calendar, Collection $places, Collection $services, array $suggestions, ?int $requestedPlace): void
    {
        $listings = $services->groupBy('destination_id');
        $days = (int) $trip->start_date->diffInDays($trip->end_date) + 1;
        $tripEnd = CarbonImmutable::instance($trip->end_date);
        $guideRequested = $trip->needs_guide || $trip->guide_with_vehicle;
        $used = [];
        $usedServices = [];
        $travelTime = app(TripTravelTime::class);
        $previousPlace = $travelTime->origin($places, $trip->starting_location);
        $spent = 0.0;
        $sort = 0;

        for ($day = 1; $day <= $days && $places->isNotEmpty(); $day++) {
            $date = CarbonImmutable::instance($trip->start_date)->addDays($day - 1);
            $suggested = $suggestions[$day] ?? null;
            $laterSuggestions = collect($suggestions)->filter(fn ($entry, $index) => $index > $day)->sortKeys();
            $nextSuggested = $places->firstWhere('id', $laterSuggestions->first()['destination_id'] ?? null);
            $choices = $places->map(function ($place) use ($listings, $trip, $guideRequested, $day, $days, $used, $usedServices, $interests, $suggested, $previousPlace, $requestedPlace, $laterSuggestions, $nextSuggested, $travelTime) {
                $groups = $this->dailyServiceGroups($listings->get($place->id, collect()), $trip, $guideRequested, $day < $days);
                $preferred = $suggested && $suggested['destination_id'] === $place->id;
                $rank = array_flip($preferred ? $suggested['service_ids'] : []);
                foreach ($groups as $kind => $group) {
                    $groups[$kind] = $group->sortBy(fn ($service) => [
                        (int) ($kind !== 'stay' && isset($usedServices[$service->id])),
                        $rank[$service->id] ?? PHP_INT_MAX,
                    ]);
                }
                $matchesInterest = in_array(strtolower($place->category->name), $interests, true);
                $startingLocation = strtolower(trim((string) $trip->starting_location));
                $startsHere = $day === 1 && $startingLocation !== ''
                    && in_array($startingLocation, [strtolower($place->name), strtolower($place->governorate)], true);

                $transfer = $travelTime->minutes($previousPlace, $place);

                return [
                    'place' => $place, 'groups' => $groups,
                    'transfer' => $transfer,
                    'score' => ($preferred ? 35 : 0) + ($groups['activity']->isNotEmpty() ? 12 : 0)
                        + ($guideRequested && $groups['guide']->isNotEmpty() ? 12 : 0)
                        + ($groups['restaurant']->isNotEmpty() ? 4 : 0) + ($groups['stay']->isNotEmpty() ? 4 : 0)
                        + ($matchesInterest ? 6 : 0) + ($startsHere ? 24 : 0)
                        + ($day === 1 && $requestedPlace === $place->id ? 130 : 0)
                        - $transfer / 4 - 55 * ($used[$place->id] ?? 0)
                        - ($laterSuggestions->contains('destination_id', $place->id) ? 45 : 0)
                        - ($nextSuggested ? $travelTime->minutes($place, $nextSuggested) / 4 : 0),
                ];
            })->sortByDesc('score');

            $best = null;
            $maximumCoverage = 2 + (int) $guideRequested + (int) ($day < $days);
            $dailyBudget = $trip->budget === null ? null : max(0, ((float) $trip->budget - $spent) / ($days - $day + 1));
            $transportEstimate = $trip->transportation_required ? 18 : 0;
            foreach ($choices as $choice) {
                $entryCost = (float) $choice['place']->entry_fee * $trip->travelers_count;
                $scheduled = $this->scheduleDay($choice['groups'], $trip, $date, $tripEnd, $calendar, $choice['transfer'],
                    (int) ($choice['place']->recommended_duration ?: 90), $dailyBudget === null ? null : max(0, $dailyBudget - $entryCost - $transportEstimate));
                $coverage = count(array_diff_key($scheduled['services'], ['dinner' => true]));
                $weightedCoverage = $coverage + (isset($scheduled['services']['activity']) ? 2 : 0)
                    + (isset($scheduled['services']['guide']) ? 2 : 0) + ($scheduled['visit'] ? 3 : 0);
                $estimated = $entryCost + collect($scheduled['services'])->sum('option.total');
                $fitsBudget = $dailyBudget === null || $estimated + $transportEstimate <= $dailyBudget;
                $quality = $choice['score'] + $weightedCoverage * 8;
                if ($best === null || [$fitsBudget, $quality] > [$best['fitsBudget'], $best['quality']]) {
                    $best = $choice + ['scheduled' => $scheduled['services'], 'visit' => $scheduled['visit'],
                        'quality' => $quality, 'fitsBudget' => $fitsBudget, 'cost' => $estimated];
                }
                if ($coverage === $maximumCoverage && $fitsBudget && $scheduled['visit'] && $best['place']->id === $choice['place']->id) {
                    break;
                }
            }

            $place = $best['place'];
            $spent += $best['cost'];
            $used[$place->id] = ($used[$place->id] ?? 0) + 1;
            $departure = $this->dayDeparture($trip, $date);
            $notes = array_filter([$place->famous_for,
                $place->official_url ? 'Check the linked site information for visitor access and opening hours.' : null,
                $place->entry_fee === null ? 'Admission is not included in the estimate. Check the current fee before visiting.' : null,
                $best['transfer'] > 0 && $previousPlace
                    ? 'Travel from '.$previousPlace->name.' at '.$departure->format('H:i').'. Allow '.$best['transfer']
                        .' minutes including arrival buffer. Scheduled stops start at or after '.$departure->addMinutes($best['transfer'])->format('H:i').'.'
                    : null,
                $day === 1 && $trip->starting_location && ! $previousPlace ? 'The starting location could not be matched. Verify the drive before booking.' : null,
                ! $best['visit'] ? 'Visit time is flexible. Confirm opening hours before adding reservations around it.' : null]);
            $trip->items()->create([
                'destination_id' => $place->id, 'title' => $place->name, 'day_number' => $day, 'item_type' => 'destination',
                'estimated_cost' => (float) $place->entry_fee * $trip->travelers_count,
                'start_at' => $best['visit'][0] ?? null, 'end_at' => $best['visit'][1] ?? null,
                'sort_order' => ++$sort, 'notes' => implode(' ', $notes) ?: null,
            ]);
            foreach ($best['scheduled'] as ['service' => $service, 'option' => $option]) {
                $usedServices[$service->id] = true;
                $trip->items()->create([
                    'service_id' => $service->id, 'destination_id' => $place->id, 'resource_id' => $option['resource_id'],
                    'title' => $service->name, 'day_number' => $day, 'item_type' => 'service', 'estimated_cost' => $option['total'],
                    'start_at' => CarbonImmutable::parse($option['start_at']), 'end_at' => CarbonImmutable::parse($option['end_at']),
                    'sort_order' => ++$sort,
                ]);
            }
            foreach ([
                [$trip->transportation_required, 'Local transport estimate', $transportEstimate, null],
                [$trip->food_preferences && ! isset($best['scheduled']['restaurant']), 'Meal estimate', 12 * $trip->travelers_count, $trip->food_preferences],
            ] as [$include, $title, $estimate, $notes]) {
                if ($include) {
                    $trip->items()->create(['title' => $title, 'day_number' => $day, 'item_type' => 'expense',
                        'estimated_cost' => $estimate, 'sort_order' => ++$sort, 'notes' => $notes]);
                    $spent += $estimate;
                }
            }
            $previousPlace = $place;
        }
        $trip->items()->orderBy('day_number')->orderBy('start_at')->orderBy('sort_order')->get()
            ->each(fn ($item, $index) => $item->update(['sort_order' => $index + 1]));
    }

    private function dailyServiceGroups(Collection $services, Trip $trip, bool $guideRequested, bool $overnight): array
    {
        $food = strtolower(trim((string) $trip->food_preferences));
        $terms = array_filter(preg_split('/[\s,;]+/', $food) ?: [], fn ($term) => strlen($term) > 2);

        return [
            'guide' => $guideRequested ? $services->filter(fn ($service) => $service->service_type === 'guide'
                && (! $trip->preferred_language || $service->provider->languages->contains(fn ($language) =>
                    $language->is_active && ! $language->is_deleted && strcasecmp($language->language_code, $trip->preferred_language) === 0))) : collect(),
            'activity' => $services->where('service_type', 'activity'),
            'stay' => $overnight ? $services->filter(fn ($service) => in_array($service->service_type, ['hotel', 'camp', 'guesthouse'], true)
                && $service->pricing_type === 'night'
                && (in_array($trip->accommodation_type, [null, 'any'], true) || $service->service_type === $trip->accommodation_type)) : collect(),
            'restaurant' => $services->where('service_type', 'restaurant')->sortByDesc(function ($service) use ($terms) {
                $description = strtolower($service->name.' '.$service->description);

                return count(array_filter($terms, fn ($term) => str_contains($description, $term)));
            }),
        ];
    }

    private function dayDeparture(Trip $trip, CarbonImmutable $date): CarbonImmutable
    {
        $departure = $date->setHour($trip->planning_pace === 'relaxed' ? 10 : 8);
        $current = CarbonImmutable::now($date->timezone);

        return $departure->isSameDay($current) && $departure < $current
            ? $current->setSecond(0)->addMinute()
            : $departure;
    }

    private function scheduleDay(array $groups, Trip $trip, CarbonImmutable $date, CarbonImmutable $tripEnd, AvailabilityCalendar $calendar,
        int $transfer, int $visitMinutes, ?float $remaining): array
    {
        $endHour = match ($trip->planning_pace) {
            'relaxed' => 19, 'full' => 22, default => 21,
        };
        $first = $this->dayDeparture($trip, $date)->addMinutes($transfer);
        $last = $date->setHour($endHour);
        $buffer = $trip->planning_pace === 'relaxed' ? 30 : 15;
        $scheduled = [];
        $busy = [];
        $choose = function (string $kind, Collection $services, CarbonImmutable $from, CarbonImmutable $until) use (
            $calendar, $trip, $date, $tripEnd, $first, $last, $buffer, &$busy, &$scheduled, &$remaining
        ): void {
            foreach ($services->take(12) as $service) {
                $matches = function (array $option) use ($busy, $kind, $trip, $from, $until, $first, $last, $buffer, $remaining) {
                    if ($kind === 'guide' && $trip->guide_with_vehicle && ! $option['resource_id']) {
                        return false;
                    }
                    $start = CarbonImmutable::parse($option['start_at']);
                    $end = $kind === 'stay' ? $start->addMinutes(30) : CarbonImmutable::parse($option['end_at']);
                    if ($start < $first || $start < $from || $start >= $until || $end > $last
                        || ($remaining !== null && $option['total'] > $remaining)) {
                        return false;
                    }
                    foreach ($busy as [$from, $until]) {
                        if ($start < $until->addMinutes($buffer) && $end->addMinutes($buffer) > $from) {
                            return false;
                        }
                    }

                    return true;
                };
                $option = $calendar->tripOptions($service, $date, $trip->travelers_count, 1, $tripEnd, $matches)[0] ?? null;
                if ($option) {
                    $scheduled[$kind] = compact('service', 'option');
                    $start = CarbonImmutable::parse($option['start_at']);
                    $busy[] = [$start, $kind === 'stay' ? $start->addMinutes(30) : CarbonImmutable::parse($option['end_at'])];
                    if ($remaining !== null) {
                        $remaining -= $option['total'];
                    }
                    break;
                }
            }
        };
        $choose('guide', $groups['guide'], $first, $last);
        $visit = null;
        if (isset($scheduled['guide'])) {
            $visit = $busy[0];
        } else {
            $visitStart = $first;
            $visitEnd = $visitStart->addMinutes(min(max($visitMinutes, 45), 180));
            if ($visitStart->isFuture() && $visitEnd <= $last) {
                $busy[] = $visit = [$visitStart, $visitEnd];
            }
        }

        // Reserve room for a meal and afternoon activity before checking in.
        $choose('restaurant', $groups['restaurant'], $date->setTime(11, 30), $date->setHour(15));
        $choose('activity', $groups['activity'], $date->setHour(14), $last);
        if (! isset($scheduled['activity'])) {
            $choose('activity', $groups['activity'], $first, $date->setHour(14));
        }
        $choose('stay', $groups['stay'], $date->setHour(15), $last);
        if (! isset($scheduled['restaurant'])) {
            $choose('restaurant', $groups['restaurant'], $date->setHour(15), $last);
        }
        if ($trip->planning_pace === 'full' && isset($scheduled['restaurant'])
            && CarbonImmutable::parse($scheduled['restaurant']['option']['start_at'])->hour < 15) {
            $lunchProvider = $scheduled['restaurant']['service']->provider_id;
            $choose('dinner', $groups['restaurant']->where('provider_id', '!=', $lunchProvider), $date->setHour(18), $last);
        }

        return ['services' => $scheduled, 'visit' => $visit];
    }

    private function travelConflictCheck(Trip $trip, int $day, ?Destination $place, ?int $editing): \Closure
    {
        if (! $place) {
            return static fn () => false;
        }
        $travelTime = app(TripTravelTime::class);
        $stops = $trip->items()->whereBetween('day_number', [$day - 1, $day + 1])->where('destination_id', '!=', $place->id)
            ->whereNotNull('start_at')->whereNotNull('end_at')
            ->when($editing, fn ($items) => $items->whereKeyNot($editing))
            ->with(['destination', 'service'])->get()->filter(fn ($item) => $item->destination)
            ->map(fn ($item) => [
                CarbonImmutable::instance($item->start_at),
                CarbonImmutable::instance($item->service?->pricing_type === 'night'
                    ? $item->start_at->copy()->addMinutes(30) : $item->end_at),
                $travelTime->minutes($item->destination, $place),
            ]);

        return static fn ($start, $end) => $stops->contains(
            fn ($stop) => $start < $stop[1]->addMinutes($stop[2]) && $end > $stop[0]->subMinutes($stop[2]),
        );
    }

    private function busyTimes(Trip $trip, CarbonImmutable $date, ?int $editing, bool $overnight): Collection
    {
        $pricing = $overnight ? '=' : '!=';
        $until = $overnight ? $trip->end_date->copy()->addDay()->startOfDay() : $date->startOfDay()->addDay();
        $times = $trip->items()->when($editing, fn ($items) => $items->whereKeyNot($editing))
            ->whereHas('service', fn ($services) => $services->where('pricing_type', $pricing, 'night'))
            ->where('start_at', '<', $until)->where('end_at', '>', $date->startOfDay())
            ->get(['start_at', 'end_at']);
        if ($trip->user_id) {
            $times = $times->concat(Booking::where('user_id', $trip->user_id)->where('record_type', 'booking')
                ->where('status', 'confirmed')
                ->whereHas('service', fn ($services) => $services->where('pricing_type', $pricing, 'night'))
                ->where('start_at', '<', $until)->where('end_at', '>', $date->startOfDay())
                ->get(['start_at', 'end_at']));
        }

        return $times;
    }

    private function overlaps(Collection $times, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return $times->contains(fn ($time) => $time->start_at < $end && $time->end_at > $start);
    }

    private function authorizeTrip(Request $request, Trip $trip): void
    {
        $guest = $request->session()->get('trip_tokens.'.$trip->id);
        abort_unless($trip->belongsToTraveler($request->user(), $guest), 404);
    }

    private function ensureStopCanChange(Trip $trip, TripItem $stop): void
    {
        $items = $trip->items()->where('day_number', $stop->day_number)->where('destination_id', $stop->destination_id);
        if ((clone $items)->where('item_type', 'service')->exists()
            && ! $items->where('item_type', 'destination')->whereKeyNot($stop->id)->exists()) {
            throw ValidationException::withMessages(['destination_id' => 'Remove the services linked to this destination on this day before changing the stop.']);
        }
    }

    private function editable(Trip $trip): Trip
    {
        $locked = Trip::lockForUpdate()->findOrFail($trip->id);
        abort_if($locked->status === 'booked', 409, 'This trip is already booked.');

        return $locked;
    }

    private function checkLength(array $data): void
    {
        if (CarbonImmutable::parse($data['start_date'])->diffInDays($data['end_date']) > 13) {
            throw ValidationException::withMessages(['end_date' => 'Trips can span up to 14 days.']);
        }
    }

    private function rules(): array
    {
        return ['title' => 'required|string|max:100', 'start_date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'travelers_count' => 'required|integer|between:1,20', 'budget' => 'nullable|numeric|between:0,999999'];
    }
}
