<?php

namespace App\Services;

use App\Models\Destination;
use App\Models\Trip;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class TripTravelTime
{
    public function checkoutConflicts(Trip $trip, array $quotedEnds = []): array
    {
        $items = $trip->items()->whereIn('item_type', ['destination', 'service'])
            ->whereNotNull('start_at')->with(['destination', 'service'])->orderBy('start_at')->orderBy('id')->get();
        $conflicts = [];
        foreach ($items as $index => $earlier) {
            foreach ($items->slice($index + 1) as $later) {
                $differentPlaces = $earlier->destination && $later->destination && $earlier->destination_id !== $later->destination_id;
                $bothServices = $earlier->service && $later->service;
                $overnight = $earlier->service?->pricing_type === 'night';
                $bothStays = $overnight && $later->service?->pricing_type === 'night';
                if (! $differentPlaces && ! $bothServices) {
                    continue;
                }
                $end = $quotedEnds[$earlier->id] ?? $earlier->end_at ?? $earlier->start_at;
                if ($overnight && ! $bothStays) {
                    $end = $earlier->start_at->copy()->addMinutes(30);
                }
                $travel = $differentPlaces ? $this->minutes($earlier->destination, $later->destination) : 0;
                $earliest = $end->copy()->addMinutes($travel);
                if ($later->start_at < $earliest) {
                    $editable = $later->service ? $later : ($earlier->service ? $earlier : $later);
                    $other = $editable->is($later) ? $earlier : $later;
                    $conflicts[] = [
                        'day' => $editable->day_number,
                        'service_item_id' => $editable->service ? $editable->id : null,
                        'message' => sprintf('Day %d: Change %s at %s. It conflicts with %s (day %d, %s).',
                            $editable->day_number, $editable->title, $editable->start_at->format('H:i'), $other->title,
                            $other->day_number, $other->start_at->format('H:i'))
                            .($editable->is($later) ? sprintf(' Earliest start after this stop%s: %s.',
                                $travel ? " and {$travel} min of travel" : '', $earliest->format('d M, H:i')) : ''),
                    ];
                }
            }
        }

        return $conflicts;
    }

    public function origin(Collection $places, ?string $input): ?Destination
    {
        $input = $this->normalize($input ?? '');
        if ($input === '') {
            return null;
        }

        $aliases = [
            'عمان' => 'amman', 'العاصمة' => 'amman', 'العقبة' => 'aqaba', 'مطار الملك حسين' => 'aqaba',
            'البتراء' => 'petra', 'وادي موسى' => 'petra', 'wadi musa' => 'petra',
            'وادي رم' => 'wadi rum', 'جرش' => 'jerash', 'عجلون' => 'ajloun',
            'اربد' => 'irbid', 'الكرك' => 'karak', 'مادبا' => 'madaba', 'الزرقاء' => 'zarqa',
            'المفرق' => 'mafraq', 'البلقاء' => 'balqa', 'الطفيلة' => 'tafilah', 'معان' => 'ma an',
            'مطار الملكة علياء' => 'queen alia international airport', 'amm' => 'queen alia international airport',
        ];
        $input = $aliases[$input] ?? $input;
        if (str_contains($input, 'queen alia')) {
            return new Destination(['name' => 'Queen Alia International Airport', 'governorate' => 'Amman',
                'latitude' => 31.7226, 'longitude' => 35.9932]);
        }

        return $places->first(fn ($place) => $this->normalize($place->name) === $input)
            ?? ($places->contains(fn ($place) => $this->normalize($place->governorate) === $input)
                ? new Destination(['name' => ucfirst($input), 'governorate' => $places->first(fn ($place) => $this->normalize($place->governorate) === $input)->governorate])
                : null);
    }

    public function minutes(?Destination $from, Destination $to): int
    {
        if (! $from || ($from->id && $from->id === $to->id)) {
            return 0;
        }

        $route = [$this->routePoint($from), $this->routePoint($to)];
        sort($route);
        // Published drive times for common itineraries, with extra time for arrival and stops.
        $published = match (implode('|', $route)) {
            'amman|aqaba' => 270,
            'amman|petra' => 210,
            'amman|wadi rum' => 240,
            'aqaba|petra' => 140,
            'aqaba|wadi rum' => 75,
            'petra|wadi rum' => 110,
            default => null,
        };
        if ($published !== null) {
            return $published;
        }

        if ($from->latitude && $from->longitude && $to->latitude && $to->longitude) {
            $north = ((float) $from->latitude - (float) $to->latitude) * 111;
            $east = ((float) $from->longitude - (float) $to->longitude) * 95;

            return max(20, (int) ceil(hypot($north, $east) * 1.12 + 20));
        }
        if ($from->governorate === $to->governorate) {
            return 35;
        }
        $areas = ['Irbid' => 0, 'Ajloun' => 0, 'Jerash' => 0, 'Mafraq' => 0, 'Amman' => 1, 'Balqa' => 1,
            'Zarqa' => 1, 'Madaba' => 1, 'Karak' => 2, 'Tafilah' => 2, 'Ma’an' => 3, 'Aqaba' => 4];
        $distance = abs(($areas[$from->governorate] ?? 1) - ($areas[$to->governorate] ?? 1));

        return 65 + $distance * 65;
    }

    private function routePoint(Destination $place): string
    {
        return match ($this->normalize($place->name)) {
            'wadi rum' => 'wadi rum',
            'petra' => 'petra',
            default => $this->normalize($place->governorate),
        };
    }

    private function normalize(string $value): string
    {
        return Str::of($value)->lower()->replaceMatches('/[\x{064B}-\x{065F}\x{0670}]/u', '')
            ->replace(['أ', 'إ', 'آ', 'ٱ'], 'ا')->replaceMatches('/[^\p{L}\p{N}]+/u', ' ')->squish()->toString();
    }
}
