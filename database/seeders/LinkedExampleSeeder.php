<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\Category;
use App\Models\Destination;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LinkedExampleSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CatalogSeeder::class);

        DB::transaction(function (): void {
            $editor = User::where('email', 'catalog-editor@catalog.example.test')->firstOrFail();
            $heritage = Category::where('type', 'destination')->where('name', 'History')->firstOrFail();
            $restaurant = Category::where('type', 'service')->where('name', 'Restaurant')->firstOrFail();
            $operator = Category::where('type', 'provider')->where('name', 'Restaurant operator')->firstOrFail();
            $places = [
                ['petra', 'Petra', 'Ma’an', 'history', 'harvest table', 'Maya'],
                ['wadi-rum', 'Wadi Rum', 'Aqaba', 'adventure', 'desert kitchen', 'Omar'],
                ['dead-sea', 'Dead Sea', 'Balqa', 'nature', 'shore table', 'Rana'],
                ['jerash', 'Jerash', 'Jerash', 'history', 'olive kitchen', 'Kareem'],
                ['amman', 'Amman', 'Amman', 'culture', 'market table', 'Lina'],
                ['aqaba', 'Aqaba', 'Aqaba', 'adventure', 'harbor kitchen', 'Sami'],
                ['ajloun', 'Ajloun', 'Ajloun', 'nature', 'forest table', 'Nour'],
                ['dana', 'Dana Biosphere Reserve', 'Tafilah', 'nature', 'highland kitchen', 'Hadi'],
                ['madaba', 'Madaba', 'Madaba', 'culture', 'mosaic table', 'Salma'],
                ['karak', 'Karak', 'Karak', 'history', 'castle kitchen', 'Tariq'],
            ];

            foreach ($places as $index => [$slug, $name, $governorate, $interest, $concept, $firstName]) {
                $place = Destination::firstOrCreate(['name' => $name, 'governorate' => $governorate], [
                    'created_by' => $editor->id, 'category_id' => $heritage->id,
                    'description' => 'Explore the historic landmarks and local culture of '.$name.'.',
                    'famous_for' => $slug === 'madaba' ? 'Historic mosaics' : 'Historic landmarks',
                    'entry_fee' => 0, 'recommended_duration' => 120,
                ]);
                $placeImage = $place->media()->where('is_primary', true)->first()?->image_path ?? 'jordan/assets/terrain.webp';
                $place->media()->firstOrCreate(['image_path' => $placeImage], ['is_primary' => true]);
                $category = Category::firstOrCreate(['name' => 'Tasting · '.$name, 'type' => 'service'], [
                    'parent_id' => $restaurant->id, 'commission_rate' => 10, 'description' => 'Example local dining in '.$name,
                ]);

                $tourist = $this->account($slug.'-traveler', $firstName, 'tourist');
                $owner = $this->account($slug.'-host', $name, 'provider');
                $business = $name.' '.Str::title($concept).' (demo)';
                $provider = $owner->providerProfile()->firstOrCreate([], [
                    'category_id' => $operator->id, 'provider_type' => 'business', 'business_name' => $business,
                    'description' => 'Sample dining operator for the project demo.', 'governorate' => $governorate,
                    'license_number' => 'EXAMPLE-'.strtoupper($slug), 'license_path' => 'examples/catalog-license-unavailable.pdf',
                    'license_expiry_date' => now()->addYears(5)->toDateString(), 'verification_status' => 'approved',
                    'reviewed_by' => $editor->id, 'reviewed_at' => now()->subMonths(2),
                ]);
                $provider->destinationAssignments()->firstOrCreate(['destination_id' => $place->id]);
                $provider->languages()->firstOrCreate(['language_code' => 'Arabic']);
                $provider->languages()->firstOrCreate(['language_code' => 'English']);

                $price = 24 + $index * 2;
                $service = $provider->services()->firstOrCreate(['name' => $business.' tasting'], [
                    'category_id' => $category->id, 'destination_id' => $place->id, 'service_type' => 'restaurant',
                    'description' => 'Example booking for a tasting of seasonal Jordanian dishes.',
                    'price' => $price, 'pricing_type' => 'booking', 'booking_type' => 'resource',
                    'duration_minutes' => 90, 'max_participants' => 4,
                ]);
                $resource = $service->resources()->firstOrCreate(['name' => 'Tasting table'], [
                    'provider_id' => $provider->id, 'resource_type' => 'table', 'resource_number' => 'T1',
                    'capacity' => 4, 'price' => 0, 'price_mode' => 'adds',
                ]);
                foreach (range(0, 6) as $weekday) {
                    $service->availabilityRules()->firstOrCreate([
                        'provider_id' => $provider->id, 'destination_id' => $place->id, 'resource_id' => $resource->id,
                        'availability_type' => 'recurring', 'day_of_week' => $weekday,
                    ], ['start_time' => '11:00', 'end_time' => '21:00', 'capacity' => 4]);
                }
                $service->media()->firstOrCreate(['image_path' => 'jordan/assets/food.webp'], ['is_primary' => true]);

                $date = now()->subDays(6 + $index)->startOfDay();
                $trip = $tourist->trips()->firstOrCreate(['title' => $name.' tasting trip (demo)'], [
                    'start_date' => $date->toDateString(), 'end_date' => $date->toDateString(), 'budget' => 100,
                    'travelers_count' => 2, 'trip_type' => 'cultural_tour', 'planning_type' => 'manual', 'status' => 'booked',
                ]);
                $date = $trip->start_date->copy();
                $start = $date->copy()->setHour(12);
                $end = $start->copy()->addMinutes(90);
                $trip->interests()->firstOrCreate(['interest' => $interest]);
                $trip->items()->firstOrCreate(['day_number' => 1, 'item_type' => 'destination', 'destination_id' => $place->id], [
                    'title' => $name, 'start_at' => $date->copy()->setHour(10), 'estimated_cost' => (float) $place->entry_fee * 2, 'sort_order' => 1,
                ]);
                $item = $trip->items()->firstOrCreate(['day_number' => 1, 'item_type' => 'service', 'service_id' => $service->id], [
                    'destination_id' => $place->id, 'resource_id' => $resource->id, 'title' => $service->name,
                    'start_at' => $start, 'end_at' => $end, 'estimated_cost' => $price, 'sort_order' => 2,
                ]);

                $reference = 'DEMO-LINKED-'.strtoupper($slug);
                $bookedAt = $date->copy()->subDay();
                $settlesAt = $end->copy()->addDays(30);
                $order = Booking::firstOrCreate(['booking_number' => $reference.'-ORDER'], [
                    'record_type' => 'order', 'user_id' => $tourist->id, 'trip_id' => $trip->id,
                    'invoice_number' => $reference.'-INVOICE', 'total_price' => $price,
                    'status' => 'paid', 'confirmed_at' => $bookedAt, 'created_at' => $bookedAt,
                ]);
                $booking = $order->children()->firstOrCreate(['booking_number' => $reference.'-BOOKING'], [
                    'record_type' => 'booking', 'user_id' => $tourist->id, 'trip_id' => $trip->id, 'trip_item_id' => $item->id,
                    'service_id' => $service->id, 'resource_id' => $resource->id, 'service_name' => $service->name,
                    'resource_name' => $resource->name, 'start_at' => $item->start_at, 'end_at' => $item->end_at,
                    'participants_count' => 2, 'quantity' => 1, 'unit_price' => $price, 'resource_price' => 0,
                    'total_price' => $price, 'commission_rate' => 10, 'status' => 'completed', 'settlement_status' => 'pending',
                    'settlement_due_at' => $settlesAt, 'objection_deadline' => $settlesAt,
                    'confirmed_at' => $bookedAt, 'completed_at' => $end, 'created_at' => $bookedAt,
                ]);
                Transaction::firstOrCreate(['reference' => $reference.'-PAYMENT'], [
                    'booking_id' => $order->id, 'user_id' => $tourist->id, 'transaction_type' => 'payment',
                    'source_party' => 'tourist', 'beneficiary_party' => 'booking_funds',
                    'amount' => $price, 'status' => 'succeeded', 'processed_at' => $bookedAt,
                ]);
                foreach ([
                    ['provider_earning', 'provider', $price * .9],
                    ['platform_commission', 'platform', $price * .1],
                ] as [$type, $party, $amount]) {
                    $booking->transactions()->firstOrCreate(['reference' => $reference.'-'.strtoupper($type)], [
                        'provider_id' => $provider->id, 'transaction_type' => $type, 'source_party' => 'booking_funds',
                        'beneficiary_party' => $party, 'amount' => $amount, 'status' => 'recorded', 'processed_at' => $bookedAt,
                    ]);
                }
                $booking->review()->firstOrCreate([], [
                    'rating' => 4 + $index % 2,
                    'comment' => 'Demo review for the tasting in '.$name.'.',
                ]);

                $post = $tourist->posts()->firstOrCreate(['content' => 'Demo travel journal: a local tasting in '.$name.'.'], [
                    'destination_id' => $place->id, 'provider_id' => $provider->id, 'post_type' => 'experience',
                ]);
                $post->media()->firstOrCreate(['image_path' => $placeImage], ['is_primary' => true]);
                $post->reactions()->firstOrCreate(['user_id' => $owner->id], ['reaction_type' => 'helpful']);
                $tourist->favorites()->firstOrCreate(['destination_id' => $place->id]);
                $tourist->favorites()->firstOrCreate(['service_id' => $service->id]);
                $tourist->notifications()->firstOrCreate(['type' => 'booking', 'action_url' => '/checkout/'.$order->id], [
                    'title' => 'Demo trip completed', 'message' => 'Your example tasting trip to '.$name.' is ready to review.',
                ]);
            }
        });
    }

    private function account(string $slug, string $firstName, string $role): User
    {
        $user = User::firstOrNew(['email' => $slug.'@demo.example.test']);
        if (! $user->exists) {
            $user->forceFill([
                'first_name' => $firstName, 'last_name' => 'Demo', 'role' => $role, 'password' => Str::random(64),
            ])->save();
        }

        return $user;
    }
}
