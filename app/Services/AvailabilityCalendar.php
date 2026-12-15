<?php

namespace App\Services;

use App\Models\Availability;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceResource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class AvailabilityCalendar
{
    public function quote(Service $service, array $input, ?int $ignore = null, ?float $rate = null): array
    {
        $provider = $service->provider;
        $category = $service->category;
        $this->require($service->status === 'active' && $provider->verification_status === 'approved'
            && $provider->user->status === 'active' && $category->is_active && ! $category->is_deleted,
            'This service is unavailable.');

        $people = (int) $input['participants_count'];
        $nights = $service->pricing_type === 'night' ? (int) ($input['quantity'] ?? 1) : 1;
        $start = CarbonImmutable::parse($input['start_at']);
        $this->require($people > 0 && ($service->max_participants === null || $people <= $service->max_participants)
            && $nights >= 1 && $nights <= 30 && $start->isFuture(), 'Choose a future time and a valid party size.');
        $minutes = $service->duration_minutes ?? 60;
        $end = $service->pricing_type === 'night' ? $start->addDays($nights)->setTime(10, 0) : $start->addMinutes($minutes);
        $resource = isset($input['resource_id'])
            ? ServiceResource::where('provider_id', $service->provider_id)->where('status', 'active')->find($input['resource_id'])
            : null;
        $validResource = $resource && $resource->capacity >= $people && (
            $resource->service_id === $service->id ||
            ($service->booking_type === 'full_day' && $resource->resource_type === 'vehicle' && $resource->service_id === null)
        );
        $this->require(($service->booking_type !== 'resource' && ! isset($input['resource_id'])) || $validResource, 'Select an available resource with enough capacity.');

        $active = Booking::where('record_type', 'booking')->whereIn('status', ['confirmed', 'completed'])
            ->when($ignore !== null, fn ($query) => $query->whereKeyNot($ignore));
        if ($resource) {
            $this->require(! (clone $active)->where('resource_id', $resource->id)->where('start_at', '<', $end)
                ->where('end_at', '>', $start)->exists(), 'The selected resource is already booked.');
        }
        if ($service->booking_type === 'full_day') {
            $this->require(! (clone $active)->whereDate('start_at', $start->toDateString())
                ->whereHas('service', fn ($query) => $query->where('provider_id', $provider->id))->exists(), 'The guide is already booked on this date.');
        }
        $overlap = (clone $active)->where('service_id', $service->id)->where('start_at', '<', $end)
            ->where('end_at', '>', $start);
        if ($service->booking_type === 'appointment') {
            $this->require(! (clone $overlap)->exists(), 'That appointment is already booked.');
        }
        $reserved = $service->booking_type === 'capacity' ? $this->peak($overlap->get(), $start, $end) : 0;

        $rules = $this->rules($service, $resource);

        for ($day = 0; $day < $nights; $day++) {
            $this->checkRules($rules, $resource, $service, $start->addDays($day), $end, $people + $reserved);
        }

        $quantity = match ($service->pricing_type) {
            'person' => $people, 'night' => $nights, 'hour' => (int) ceil($minutes / 60), default => 1,
        };
        $unit = (float) ($resource?->price_mode === 'replaces' ? $resource->price : $service->price);
        $extra = (float) ($resource?->price_mode === 'adds' ? $resource->price : 0);

        return [
            'service_id' => $service->id, 'service_name' => $service->name, 'resource_id' => $resource?->id,
            'resource_name' => $resource?->name, 'start_at' => $start, 'end_at' => $end, 'participants_count' => $people,
            'quantity' => $quantity, 'unit_price' => $unit, 'resource_price' => $extra,
            'total_price' => round($unit * $quantity + $extra, 3), 'commission_rate' => $rate ?? (float) $category->commission_rate,
        ];
    }

    public function tripOptions(Service $service, CarbonImmutable $date, int $people, int $nights, CarbonImmutable $tripEnd,
        ?callable $firstMatching = null, bool $includeUnavailable = false): array
    {
        $resources = match ($service->booking_type) {
            'resource' => $includeUnavailable ? $service->resources : $service->resources->where('status', 'active')->where('capacity', '>=', $people),
            'full_day' => collect([null])->concat($service->provider->resources->where('status', 'active')
                ->where('resource_type', 'vehicle')->whereNull('service_id')->where('capacity', '>=', $people)),
            default => collect([null]),
        };
        $options = [];
        foreach ($resources as $resource) {
            $times = [];
            foreach ($this->rules($service, $resource) as $rule) {
                $applies = $rule->availability_type === 'specific_date'
                    ? $rule->available_date?->isSameDay($date)
                    : $rule->day_of_week === $date->dayOfWeek;
                if (! $applies || (! $rule->is_available && ! $includeUnavailable)) {
                    continue;
                }
                $end = $date->setTimeFromTimeString($rule->end_time);
                for ($time = $date->setTimeFromTimeString($rule->start_time); $time < $end; $time = $time->addMinutes(30)) {
                    if ($time->isFuture()) {
                        $times[$time->format('H:i')] = $time->setSecond(0);
                    }
                }
            }
            ksort($times);
            foreach ($times as $time => $start) {
                $reason = null;
                try {
                    $quote = $this->quote($service, [
                        'start_at' => $start, 'participants_count' => $people, 'quantity' => $nights, 'resource_id' => $resource?->id,
                    ]);
                } catch (ValidationException) {
                    if (! $includeUnavailable) {
                        continue;
                    }
                    $reason = 'Unavailable for booking';
                    $quote = [
                        'end_at' => $service->pricing_type === 'night' ? $start->addDays($nights)->setTime(10, 0)
                            : $start->addMinutes($service->duration_minutes ?? 60),
                        'total_price' => null,
                    ];
                }
                if ($quote['end_at']->toDateString() > $tripEnd->toDateString()) {
                    if (! $includeUnavailable) {
                        continue;
                    }
                    $reason ??= 'Ends after your trip';
                }
                $option = [
                    'time' => $time, 'end' => $quote['end_at']->format($service->pricing_type === 'night' ? 'd M, H:i' : 'H:i'),
                    'resource_id' => $resource?->id, 'resource_name' => $resource?->name,
                    'capacity' => $resource?->capacity, 'total' => $quote['total_price'],
                    'start_at' => $start->toIso8601String(), 'end_at' => $quote['end_at']->toIso8601String(),
                ];
                if ($includeUnavailable) {
                    $option['reason'] = $reason;
                    $option['available'] = $reason === null;
                }
                if ($firstMatching) {
                    if ($firstMatching($option)) {
                        return [$option];
                    }
                    continue;
                }
                $options[] = $option;
                if ($service->booking_type === 'full_day' && ! $includeUnavailable) {
                    break;
                }
            }
        }

        return $options;
    }

    public function hasAvailability(Service $service, CarbonImmutable $from, CarbonImmutable $to, int $people, bool $vehicle): bool
    {
        $resources = match (true) {
            $vehicle => $service->provider->resources()->where('resource_type', 'vehicle')->where('status', 'active')->get(),
            $service->booking_type === 'resource' => $service->resources()->where('status', 'active')->get(),
            default => collect([null]),
        };
        foreach ($resources as $resource) {
            $rules = $this->rules($service, $resource)->where('is_available', true);
            $times = $rules->pluck('start_time')->merge(['08:00:00', '09:00:00', '12:00:00', '14:00:00', '15:00:00', '18:00:00'])->unique();
            $nights = $service->pricing_type === 'night' ? max(1, (int) $from->diffInDays($to)) : 1;
            for ($date = $from; $date <= $to; $date = $date->addDay()) {
                foreach ($times as $time) {
                    try {
                        $this->quote($service, ['start_at' => $date->setTimeFromTimeString($time),
                            'participants_count' => $people, 'resource_id' => $resource?->id, 'quantity' => $nights]);

                        return true;
                    } catch (ValidationException) {
                        continue;
                    }
                }
                if ($service->pricing_type === 'night') {
                    break;
                }
            }
        }

        return false;
    }

    private function rules(Service $service, ?ServiceResource $resource): Collection
    {
        return Availability::where('is_active', true)->where('is_deleted', false)
            ->where(fn ($query) => $query->whereNull('service_id')->orWhere('service_id', $service->id))
            ->where(fn ($query) => $query->whereNull('provider_id')->orWhere('provider_id', $service->provider_id))
            ->where(fn ($query) => $query->whereNull('destination_id')->orWhere('destination_id', $service->destination_id))
            ->where(fn ($query) => $query->whereNull('resource_id')->when($resource, fn ($q) => $q->orWhere('resource_id', $resource->id)))
            ->get();
    }

    private function peak(Collection $bookings, CarbonImmutable $start, CarbonImmutable $end): int
    {
        $events = [];
        foreach ($bookings as $booking) {
            $from = max($start->timestamp, $booking->start_at->timestamp);
            $to = min($end->timestamp, $booking->end_at->timestamp);
            $events[$from] = ($events[$from] ?? 0) + $booking->participants_count;
            $events[$to] = ($events[$to] ?? 0) - $booking->participants_count;
        }
        ksort($events, SORT_NUMERIC);
        $current = $peak = 0;
        foreach ($events as $change) {
            $current += $change;
            $peak = max($peak, $current);
        }

        return $peak;
    }

    private function checkRules(Collection $rules, ?ServiceResource $resource, Service $service, CarbonImmutable $date, CarbonImmutable $end, int $capacity): void
    {
        $specific = $rules->filter(fn ($row) => $row->availability_type === 'specific_date' && $row->available_date?->isSameDay($date));
        $this->require(!$specific->contains(fn ($row) => !$row->is_available
            && $row->start_time === '00:00:00' && $row->end_time === '23:59:59'), 'This date is blocked.');
        $matched = $specific->isNotEmpty() ? $specific : $rules->filter(fn ($row) => $row->availability_type === 'recurring' && $row->day_of_week === $date->dayOfWeek);
        if ($resource && $matched->contains(fn ($row) => $row->resource_id === $resource->id)) {
            $matched = $matched->where('resource_id', $resource->id);
        }
        $startTime = $date->format('H:i:s');
        $matched = $matched->filter(fn ($row) => $row->start_time <= $startTime && $row->end_time > $startTime
            && ($service->pricing_type === 'night' || ($end->isSameDay($date) && $row->end_time >= $end->format('H:i:s'))));
        $this->require(! $matched->contains(fn ($row) => ! $row->is_available)
            && $matched->contains(fn ($row) => $row->is_available && ($row->capacity === null || $row->capacity >= $capacity)),
            'The selected date, time or capacity is unavailable.');
    }

    private function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['booking' => $message]);
        }
    }
}
