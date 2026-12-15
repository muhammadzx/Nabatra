<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\User;
use App\Services\Catalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RegionalServiceSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $admin = User::whereEmail(DemoMonthSeeder::ACCOUNTS['admin'][0])->where('role', 'admin')->lockForUpdate()->firstOrFail();
            $categories = DB::table('categories')->where('type', 'service')->whereIn('name', ['Guide', 'Restaurant'])->pluck('id', 'name');
            $guideCategory = DB::table('categories')->where('type', 'provider')->where('name', 'Independent guide')->value('id');
            $operators = Service::whereHas('provider.user', fn ($users) => $users->where('email', 'like', 'operator-%@demo.example.test'))
                ->where('name', 'like', '% · small-group shuttle')->with(['provider', 'destination'])->get();
            foreach ($operators as $operator) {
                $place = $operator->destination;
                $existing = Catalog::services()->where('destination_id', $place->id)
                    ->whereIn('service_type', ['guide', 'restaurant'])->pluck('service_type');
                if (! $existing->contains('guide')) {
                    $slug = Str::slug($place->name);
                    $guide = User::firstOrNew(['email' => 'guide-'.$slug.'@demo.example.test']);
                    if (! $guide->exists) {
                        $guide->forceFill([
                            'first_name' => $place->governorate, 'last_name' => 'Guide (demo)',
                            'role' => 'provider', 'password' => Str::random(40), 'email_verified_at' => now(),
                        ])->save();
                    }
                    $owner = $guide->providerProfile()->firstOrCreate([], [
                        'category_id' => $guideCategory, 'provider_type' => 'guide', 'business_name' => $place->name.' Local Guides (demo)',
                        'governorate' => $place->governorate, 'license_number' => 'SAMPLE-LOCAL-GUIDE-'.strtoupper($slug),
                        'license_path' => 'provider-licenses/demo-application.pdf', 'license_expiry_date' => now()->addYear()->toDateString(),
                        'verification_status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now(),
                    ]);
                    $owner->destinationAssignments()->firstOrCreate(['destination_id' => $place->id]);
                    foreach (['Arabic', 'English'] as $language) {
                        $owner->languages()->firstOrCreate(['language_code' => $language]);
                    }
                    $service = $owner->services()->firstOrCreate(['name' => $place->name.' guided introduction (demo)'], [
                        'category_id' => $categories['Guide'], 'destination_id' => $place->id, 'service_type' => 'guide',
                        'description' => 'Meet a local guide for a small-group introduction to '.$place->name.' and its main points of interest.',
                        'price' => 55, 'pricing_type' => 'group', 'booking_type' => 'full_day', 'duration_minutes' => 180, 'max_participants' => 6,
                    ]);
                    $this->weeklyAvailability($service, '09:00', '17:00');
                }
                if (! $existing->contains('restaurant')) {
                    $service = $operator->provider->services()->firstOrCreate(['name' => $place->name.' Jordanian lunch (demo)'], [
                        'category_id' => $categories['Restaurant'], 'destination_id' => $place->id, 'service_type' => 'restaurant',
                        'description' => 'Reserve a set lunch with seasonal Jordanian dishes. Ask the host about dietary options.',
                        'price' => 16, 'pricing_type' => 'person', 'booking_type' => 'capacity', 'duration_minutes' => 75, 'max_participants' => 8,
                    ]);
                    $this->weeklyAvailability($service, '12:00', '20:00');
                }
            }
        });
    }

    private function weeklyAvailability(Service $service, string $start, string $end): void
    {
        foreach (range(0, 6) as $weekday) {
            $service->availabilityRules()->firstOrCreate([
                'provider_id' => $service->provider_id, 'destination_id' => $service->destination_id,
                'availability_type' => 'recurring', 'day_of_week' => $weekday, 'resource_id' => null,
            ], ['start_time' => $start, 'end_time' => $end, 'capacity' => $service->max_participants, 'is_available' => true]);
        }
    }
}
