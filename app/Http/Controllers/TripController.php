<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use App\Models\TripItem;
use App\Services\AvailabilityCalendar;
use App\Services\Catalog;
use App\Services\GeminiTripPlanner;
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
            return view('jordan.live.planner', [
                'trips' => $request->user()?->trips()->latest()->get() ?? Trip::whereNull('user_id')
                    ->whereIn('guest_token', collect($request->session()->get('trip_tokens', []))->map(fn ($token) => hash('sha256', $token)))->latest()->get(),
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

    public function serviceOptions(Request $request, Trip $trip, int $service, AvailabilityCalendar $calendar)
    {
        $this->authorizeTrip($request, $trip);
        abort_if($trip->status === 'booked', 409);
        $days = (int) $trip->start_date->diffInDays($trip->end_date) + 1;
        $data = $request->validate([
            'day_number' => 'required|integer|between:1,'.$days,
            'quantity' => 'nullable|integer|between:1,30',
        ]);
        $service = Catalog::services()->whereNotNull('destination_id')->with(['resources', 'provider.resources', 'provider.user'])->findOrFail($service);
        $date = CarbonImmutable::instance($trip->start_date)->addDays($data['day_number'] - 1);

        return response()->json([
            'options' => $calendar->tripOptions($service, $date, $trip->travelers_count,
                $data['quantity'] ?? 1, CarbonImmutable::instance($trip->end_date)),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, AvailabilityCalendar $calendar, GeminiTripPlanner $gemini)
    {
        abort_if($request->user() && $request->user()->role !== 'tourist', 403);
        $data = $request->validate($this->rules() + [
            'planning_type' => 'required|in:manual,ai',
            'trip_type' => 'nullable|in:road_trip,family_trip,weekend_escape,solo_adventure,cultural_tour',
            'starting_location' => 'nullable|string|max:100', 'interests' => 'nullable|array|max:4',
            'interests.*' => 'in:history,nature,adventure,culture|distinct',
            'accommodation_type' => 'nullable|in:any,hotel,camp,guesthouse',
            'food_preferences' => 'nullable|string|max:500', 'preferred_language' => 'nullable|string|max:80',
            'needs_guide' => 'nullable|boolean', 'guide_with_vehicle' => 'nullable|boolean', 'transportation_required' => 'nullable|boolean',
            'destination' => 'nullable|integer',
        ]);
        $this->checkLength($data);
        $places = collect();
        $services = collect();
        $suggestions = [];
        if ($data['planning_type'] === 'ai') {
            $places = Catalog::destinations()->orderBy('id')->get();
            $services = Catalog::services()->with(['resources', 'provider.languages', 'provider.resources', 'provider.user'])
                ->orderBy('price')->get();
            $preferences = collect($data)->only([
                'start_date', 'end_date', 'travelers_count', 'budget', 'trip_type', 'interests',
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
                $this->generate($trip, $data['interests'] ?? [], $calendar, $places, $services, $suggestions);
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
                if ($quote['end_at']->toDateString() > $locked->end_date->toDateString()) {
                    throw ValidationException::withMessages(['day_number' => 'The selected experience ends after the trip.']);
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
                $record['title'] = $data['title'] ?? $place->name;
                $record['destination_id'] = $place->id;
                $record['item_type'] = 'destination';
                $record['estimated_cost'] = $data['estimated_cost'] ?? (float) $place->entry_fee * $locked->travelers_count;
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

    public function move(Request $request, Trip $trip, TripItem $item)
    {
        $this->authorizeTrip($request, $trip);
        $data = $request->validate(['direction' => 'required_without:target|in:up,down', 'target' => 'nullable|integer']);
        DB::transaction(function () use ($trip, $item, $data) {
            $locked = $this->editable($trip);
            $current = $locked->items()->findOrFail($item->id);
            $rows = $locked->items()->where('day_number', $current->day_number)->where('start_at', $current->start_at)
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

    private function generate(Trip $trip, array $interests, AvailabilityCalendar $calendar, Collection $places, Collection $services, array $suggestions): void
    {
        $listings = $services->groupBy('destination_id');
        $days = (int) $trip->start_date->diffInDays($trip->end_date) + 1;
        $tripEnd = CarbonImmutable::instance($trip->end_date);
        $guideRequested = $trip->needs_guide || $trip->guide_with_vehicle;
        $used = [];
        $sort = 0;

        for ($day = 1; $day <= $days && $places->isNotEmpty(); $day++) {
            $date = CarbonImmutable::instance($trip->start_date)->addDays($day - 1);
            $suggested = $suggestions[$day] ?? null;
            $choices = $places->map(function ($place) use ($listings, $trip, $guideRequested, $day, $days, $used, $interests, $suggested) {
                $groups = $this->dailyServiceGroups($listings->get($place->id, collect()), $trip, $guideRequested, $day < $days);
                $preferred = $suggested && $suggested['destination_id'] === $place->id;
                if ($preferred && $suggested['service_ids']) {
                    $rank = array_flip($suggested['service_ids']);
                    $groups = array_map(fn ($group) => $group->sortBy(fn ($service) => $rank[$service->id] ?? PHP_INT_MAX), $groups);
                }
                $matchesInterest = in_array(strtolower($place->category->name), $interests, true);
                $startingLocation = strtolower(trim((string) $trip->starting_location));
                $startsHere = $day === 1 && $startingLocation !== ''
                    && in_array($startingLocation, [strtolower($place->name), strtolower($place->governorate)], true);

                return [
                    'place' => $place, 'groups' => $groups,
                    'score' => ($preferred ? 40 : 0) + ($groups['activity']->isNotEmpty() ? 12 : 0)
                        + ($guideRequested && $groups['guide']->isNotEmpty() ? 12 : 0)
                        + ($groups['restaurant']->isNotEmpty() ? 4 : 0) + ($groups['stay']->isNotEmpty() ? 4 : 0)
                        + ($matchesInterest ? 6 : 0) + ($startsHere ? 9 : 0) - 10 * ($used[$place->id] ?? 0),
                ];
            })->sortByDesc('score');

            $best = null;
            $maximumCoverage = 2 + (int) $guideRequested + (int) ($day < $days);
            foreach ($choices as $choice) {
                $scheduled = $this->scheduleDay($choice['groups'], $trip, $date, $tripEnd, $calendar);
                $coverage = count($scheduled);
                $weightedCoverage = $coverage + (isset($scheduled['activity']) ? 2 : 0) + (isset($scheduled['guide']) ? 2 : 0);
                $estimated = (float) $choice['place']->entry_fee * $trip->travelers_count + collect($scheduled)->sum('option.total');
                $fitsBudget = $trip->budget === null || $estimated <= (float) $trip->budget / $days;
                if ($best === null || $weightedCoverage > $best['coverage']
                    || ($weightedCoverage === $best['coverage'] && $fitsBudget && ! $best['fitsBudget'])) {
                    $best = $choice + ['scheduled' => $scheduled, 'coverage' => $weightedCoverage, 'fitsBudget' => $fitsBudget];
                }
                if ($coverage === $maximumCoverage && $fitsBudget) {
                    break;
                }
            }

            $place = $best['place'];
            $used[$place->id] = ($used[$place->id] ?? 0) + 1;
            $guideStart = $best['scheduled']['guide']['option']['start_at'] ?? null;
            $trip->items()->create([
                'destination_id' => $place->id, 'title' => $place->name, 'day_number' => $day, 'item_type' => 'destination',
                'estimated_cost' => (float) $place->entry_fee * $trip->travelers_count,
                'start_at' => $guideStart ? CarbonImmutable::parse($guideStart) : $date->setHour(10),
                'sort_order' => ++$sort, 'notes' => $place->famous_for,
            ]);
            foreach ($best['scheduled'] as ['service' => $service, 'option' => $option]) {
                $trip->items()->create([
                    'service_id' => $service->id, 'destination_id' => $place->id, 'resource_id' => $option['resource_id'],
                    'title' => $service->name, 'day_number' => $day, 'item_type' => 'service', 'estimated_cost' => $option['total'],
                    'start_at' => CarbonImmutable::parse($option['start_at']), 'end_at' => CarbonImmutable::parse($option['end_at']),
                    'sort_order' => ++$sort,
                ]);
            }
            foreach ([
                [$trip->transportation_required, 'Local transport estimate', 18, 8, null],
                [$trip->food_preferences && ! isset($best['scheduled']['restaurant']), 'Meal estimate', 12 * $trip->travelers_count, 19, $trip->food_preferences],
            ] as [$include, $title, $estimate, $hour, $notes]) {
                if ($include) {
                    $trip->items()->create(['title' => $title, 'day_number' => $day, 'item_type' => 'expense',
                        'estimated_cost' => $estimate, 'start_at' => $date->setHour($hour), 'sort_order' => ++$sort, 'notes' => $notes]);
                }
            }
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

    private function scheduleDay(array $groups, Trip $trip, CarbonImmutable $date, CarbonImmutable $tripEnd, AvailabilityCalendar $calendar): array
    {
        $scheduled = [];
        $busy = [];
        foreach ($groups as $kind => $services) {
            foreach ($services as $service) {
                $matches = function (array $option) use ($busy, $kind, $trip) {
                    if ($kind === 'guide' && $trip->guide_with_vehicle && ! $option['resource_id']) {
                        return false;
                    }
                    $start = CarbonImmutable::parse($option['start_at']);
                    $end = $kind === 'stay' ? $start->addMinutes(30) : CarbonImmutable::parse($option['end_at']);
                    if ($kind === 'restaurant' && (int) $start->format('H') < 11) {
                        return false;
                    }
                    foreach ($busy as [$from, $until]) {
                        if ($start < $until && $end > $from) {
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
                    break;
                }
            }
        }

        return $scheduled;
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
