<?php

namespace Database\Seeders;

use App\Models\Destination;
use App\Models\ProviderProfile;
use App\Models\User;
use App\Services\Catalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class NationalHeritageSeeder extends Seeder
{
    private const SERVICES = [
        'guide' => ['Guide', 'group', 'full_day', 125, 45, 6, 'Guided heritage tour'],
        'restaurant' => ['Restaurant', 'person', 'capacity', 75, 12, 12, 'Jordanian meal'],
        'activity' => ['Activity', 'group', 'capacity', 75, 18, 8, 'Heritage activity'],
        'hotel' => ['Accommodation', 'night', 'resource', 60, 48, 6, 'Hotel stay'],
        'camp' => ['Accommodation', 'night', 'resource', 60, 30, 6, 'Camp stay'],
        'guesthouse' => ['Accommodation', 'night', 'resource', 60, 36, 6, 'Guesthouse stay'],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $admin = User::whereEmail(DemoMonthSeeder::ACCOUNTS['admin'][0])->where('role', 'admin')->lockForUpdate()->firstOrFail();
            $category = DB::table('categories')->where('type', 'destination')->where('name', 'History')->value('id');
            foreach (require __DIR__.'/heritage-sites.php' as [$name, $region, $address, $history, $highlights, $minutes, $source]) {
                Destination::firstOrCreate(['name' => $name, 'governorate' => $region], [
                    'category_id' => $category, 'created_by' => $admin->id, 'address' => $address,
                    'description' => $highlights, 'history' => $history, 'famous_for' => $highlights,
                    'recommended_duration' => $minutes, 'official_url' => $source,
                ]);
            }

            $serviceCategories = DB::table('categories')->where('type', 'service')->pluck('id', 'name');
            $providerCategories = DB::table('categories')->where('type', 'provider')->pluck('id', 'name');
            $password = Hash::make(Str::random(64));
            $stamp = now()->toDateTimeString();
            $places = Catalog::destinations()->get();
            foreach ($places as $place) {
                $this->seedPlace($place, $admin->id, $password, $stamp, $serviceCategories->all(), $providerCategories->all());
            }
        });
    }

    private function seedPlace(Destination $place, int $admin, string $password, string $stamp, array $categories, array $providerCategories): void
    {
        $slug = Str::slug($place->name).'-'.Str::slug($place->governorate);
        $availability = [];
        $existing = DB::table('availability')->where('destination_id', $place->id)->where('availability_type', 'recurring')
            ->whereNull('resource_id')->get(['service_id', 'day_of_week'])->groupBy('service_id');
        foreach (self::SERVICES as $type => [$category, $pricing, $booking, $minutes, $price, $capacity, $label]) {
            for ($i = 1; $i <= 10; $i++) {
                $provider = $this->provider($place, $slug, $type, $i, $admin, $password, $providerCategories);
                $duration = $type === 'guide' ? max(60, (int) ($place->recommended_duration ?: $minutes)) : $minutes;
                $service = $provider->services()->firstOrCreate([
                    'name' => "{$place->name} · {$label} {$i} (demo)",
                ], [
                    'category_id' => $categories[$category], 'destination_id' => $place->id, 'service_type' => $type,
                    'description' => $this->description($type, $place, $i), 'pricing_type' => $pricing,
                    'booking_type' => $booking, 'duration_minutes' => $duration, 'max_participants' => $capacity,
                    'price' => $price + ($i - 1) * ($type === 'restaurant' ? 1 : 3), 'requirements' => match ($type) {
                        'guide', 'activity' => 'Bring water and suitable shoes. Site admission is separate. Verify site access before departure.',
                        'restaurant' => 'Confirm dietary requirements and allergens with the host before booking.',
                        default => 'Check-in from 15:00. Check out by 10:00. Confirm the transfer from the site.',
                    },
                ]);
                if ($pricing === 'night') {
                    $provider->resources()->firstOrCreate(['service_id' => $service->id, 'name' => $type === 'camp' ? 'Private tent' : 'Private room'], [
                        'resource_type' => $type === 'camp' ? 'tent' : 'room', 'resource_number' => strtoupper($type).'-'.$i,
                        'capacity' => $capacity, 'beds_count' => 3, 'price' => 0, 'price_mode' => 'adds',
                        'description' => 'Private unit with bedding and access to washroom facilities.',
                    ]);
                }
                $weekdays = $existing->get($service->id)?->pluck('day_of_week')->all() ?? [];
                [$from, $to] = match ($type) {
                    'guide' => ['08:30', '16:00'], 'restaurant' => ['11:30', '21:00'],
                    'activity' => ['09:00', '17:30'], default => ['10:00', '23:59'],
                };
                for ($day = 0; $day < 7; $day++) {
                    if (! in_array($day, $weekdays, true)) {
                        $availability[] = [
                            'service_id' => $service->id, 'provider_id' => $provider->id, 'destination_id' => $place->id,
                            'availability_type' => 'recurring', 'day_of_week' => $day, 'start_time' => $from, 'end_time' => $to,
                            'capacity' => $capacity, 'created_at' => $stamp, 'updated_at' => $stamp,
                        ];
                    }
                }
            }
        }
        foreach (array_chunk($availability, 250) as $batch) {
            DB::table('availability')->insert($batch);
        }
    }

    private function provider(Destination $place, string $slug, string $type, int $number, int $admin, string $password, array $categories): ProviderProfile
    {
        $operatorNumber = (int) ceil($number / 2);
        $key = $type === 'guide' ? Str::slug($place->governorate).'-guide-'.$number : $slug.'-operator-'.$type.'-'.$operatorNumber;
        $email = 'heritage-'.$key.'@demo.example.test';
        $user = User::firstOrNew(['email' => $email]);
        if (! $user->exists) {
            $user->forceFill(['first_name' => $place->governorate, 'last_name' => $type === 'guide' ? 'Guide '.$number : ucfirst($type).' demo',
                'password' => $password, 'role' => 'provider', 'email_verified_at' => now()])->save();
        }
        $category = match ($type) {
            'guide' => 'Independent guide', 'restaurant' => 'Restaurant operator', 'activity' => 'Activity operator', default => 'Accommodation host',
        };
        $provider = $user->providerProfile()->firstOrCreate([], [
            'provider_type' => $type === 'guide' ? 'guide' : 'business', 'category_id' => $categories[$category],
            'business_name' => $type === 'guide' ? $place->governorate.' Heritage Guide '.$number.' (demo)' : $place->name.' '.ucfirst($type).' partner '.$operatorNumber.' (demo)',
            'governorate' => $place->governorate, 'contact_email' => $email, 'description' => 'Illustrative bookable catalog listing for the project demo.',
            'license_number' => 'SAMPLE-HERITAGE-'.strtoupper($key), 'license_path' => 'provider-licenses/demo-application.pdf',
            'license_expiry_date' => now()->addYear()->toDateString(), 'verification_status' => 'approved', 'reviewed_by' => $admin, 'reviewed_at' => now(),
        ]);
        $provider->destinationAssignments()->firstOrCreate(['destination_id' => $place->id]);
        if ($type === 'guide') {
            foreach (['Arabic', 'English', ['French', 'Spanish', 'German'][$number % 3]] as $language) {
                $provider->languages()->firstOrCreate(['language_code' => $language]);
            }
            if ($number % 2 === 0) {
                $provider->resources()->firstOrCreate(['service_id' => null, 'name' => 'Guide vehicle'], [
                    'resource_type' => 'vehicle', 'capacity' => 6, 'price' => 20, 'price_mode' => 'adds', 'luggage_capacity' => 4,
                    'has_air_conditioning' => true, 'description' => 'Optional vehicle for the local tour.',
                ]);
            }
        }

        return $provider;
    }

    private function description(string $type, Destination $place, int $number): string
    {
        $option = ($number - 1) % 5;
        $detail = match ($type) {
            'guide' => ['An introduction to site history', 'A small-group interpretation walk', 'A slower-paced heritage tour', 'A guided route focused on architecture', 'A site orientation for first-time visitors'][$option],
            'activity' => ['A photography walk', 'An architecture walk', 'A local storytelling session', 'An illustrated heritage workshop', 'A conservation-themed orientation'][$option],
            'restaurant' => ['A seasonal Jordanian lunch', 'A vegetarian mezze menu', 'A family-style Jordanian dinner', 'A light lunch with vegetarian choices', 'A set menu of local dishes'][$option],
            default => ['A quiet private unit', 'A family-friendly unit', 'A private stay with breakfast', 'A private stay with a seating area', 'A private stay for early departures'][$option],
        };

        return $detail.' in the '.$place->name.' area. Demo offering; meeting and pickup arrangements are confirmed with the provider.';
    }
}
