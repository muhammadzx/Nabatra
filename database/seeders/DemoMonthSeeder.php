<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\User;
use App\Services\AvailabilityCalendar;
use App\Services\BookingService;
use App\Services\DatabaseUploads;
use Carbon\CarbonImmutable;
use Database\Factories\DemoTableFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

final class DemoMonthSeeder extends Seeder
{
    public const ACCOUNTS = [
        'admin' => ['admin@demo.example.test', 'JordanDemo-Admin!30'],
        'provider' => ['provider@demo.example.test', 'JordanDemo-Provider!30'],
        'tourist' => ['tourist@demo.example.test', 'JordanDemo-Tourist!30'],
    ];

    private DemoTableFactory $records;
    private CarbonImmutable $today;
    private CarbonImmutable $now;
    private int $admin;

    public function run(): void
    {
        $this->initializeClock();
        DB::transaction(function (): void {
            if (DB::table('users')->exists()) {
                throw new RuntimeException('Seed the demo on an empty database, or use the explicit local reset.');
            }
            $this->call(CatalogSeeder::class);
            $this->catalogPhotos();
            $tourists = $this->accounts();
            $services = Service::with(['destination', 'category', 'provider.user', 'provider.resources', 'resources'])
                ->where('status', 'active')->orderBy('name')->get()->values();
            $calendar = app(AvailabilityCalendar::class);
            for ($offset = 0; $offset < 30; $offset++) {
                $day = $this->today->addDays($offset);
                foreach ($services->slice($offset % $services->count())->concat($services->take($offset % $services->count())) as $service) {
                    $options = $calendar->tripOptions($service, $day, $offset % 5 === 0 ? 1 : 2, 1, $this->today->addDays(29), static fn () => true);
                    if ($options) {
                        $this->scenario($offset, $day, $service, $options[0], $tourists[$offset % count($tourists)]);
                        continue 2;
                    }
                }
                // A same-day run after business hours still needs a day-one itinerary.
                $this->scenario($offset, $day, $services->first(), null, $tourists[$offset % count($tourists)]);
            }
            $this->completedExamples($services->firstWhere('service_type', 'activity'), $tourists);
            $this->settlementExamples($services, $calendar, $tourists[0]);
            $this->supportingData($tourists[0]);
            foreach (range(1, 10) as $index) {
                DB::table('contact_messages')->insert([
                    'name'=>'Demo visitor '.$index, 'email'=>'visitor'.$index.'@example.test',
                    'subject'=>'Trip planning question '.$index,
                    'message'=>'Could you help me plan a visit to Jordan?',
                    'created_at'=>$this->now->subMinutes($index),
                ]);
            }
            $this->expandCoverage();
            $this->call(RegionalServiceSeeder::class);
            $this->call(NationalHeritageSeeder::class);
        });
    }

    public function extendExisting(): void
    {
        $this->initializeClock();
        DB::transaction(function (): void {
            $admin = User::whereEmail(self::ACCOUNTS['admin'][0])->where('role', 'admin')->lockForUpdate()->firstOrFail();
            $this->admin = $admin->id;
            $this->expandCoverage();
        });
    }

    private function initializeClock(): void
    {
        $this->now = CarbonImmutable::now('Asia/Amman')->startOfSecond();
        $this->today = $this->now->startOfDay();
        $this->records = new DemoTableFactory($this->today);
    }

    private function accounts(): array
    {
        $owner = User::where('email', 'rum-camp@catalog.example.test')->firstOrFail();
        $editor = User::where('email', 'catalog-editor@catalog.example.test')->firstOrFail();
        foreach (['admin' => $editor, 'provider' => $owner] as $role => $account) {
            [$email, $password] = self::ACCOUNTS[$role];
            $account->forceFill(['email' => $email, 'password' => $password, 'email_verified_at' => $this->today])->save();
        }
        $this->admin = $editor->id;
        $tourists = [];
        $password = Hash::make(self::ACCOUNTS['tourist'][1]);
        foreach ([
            ['Maya', 'Khalil', 'Jordanian'], ['Omar', 'Nasser', 'Jordanian'], ['Lina', 'Haddad', 'Jordanian'],
            ['Nour', 'Saleh', 'Jordanian'], ['Daniel', 'Taylor', 'British'], ['Sara', 'Bennett', 'Canadian'],
            ['Lea', 'Martin', 'French'], ['Alex', 'Morgan', 'Australian'],
        ] as $index => [$first, $last, $nationality]) {
            $tourists[] = $this->records->create('users', [
                'first_name' => $first, 'last_name' => $last, 'nationality' => $nationality,
                'gender' => ['female', 'male', 'other', 'prefer_not_to_say'][$index % 4],
                'email' => $index === 0 ? self::ACCOUNTS['tourist'][0] : 'traveler-'.($index + 1).'@demo.example.test',
                'password' => $index === 0 ? $password : Hash::make(Str::random(32)), 'role' => 'tourist',
                'status' => 'active', 'email_verified_at' => $this->today,
            ]);
        }
        foreach (['pending', 'rejected'] as $index => $status) {
            $user = $this->records->create('users', [
                'first_name' => $index ? 'Rami' : 'Hana', 'last_name' => 'Demo',
                'email' => $status.'-application@demo.example.test', 'password' => Hash::make(Str::random(32)),
                'role' => 'provider', 'status' => $index ? 'suspended' : 'inactive',
            ]);
            $this->records->create('provider_profiles', [
                'user_id' => $user, 'provider_type' => 'business', 'business_name' => $index ? 'Highland Transfers Demo' : 'Olive Grove Tours Demo',
                'governorate' => 'Ajloun', 'license_number' => 'SAMPLE-APP-'.($index + 1),
                'license_path' => 'provider-licenses/demo-application.pdf', 'license_expiry_date' => $this->today->addYear()->toDateString(),
                'verification_status' => $status, 'rejection_reason' => $index ? 'The supporting document does not show the registered activity.' : null,
                'reviewed_by' => $index ? $this->admin : null, 'reviewed_at' => $index ? $this->now : null,
            ]);
        }

        return $tourists;
    }

    private function scenario(int $index, CarbonImmutable $day, Service $service, ?array $option, int $tourist): void
    {
        $state = $index === 15 ? 'abandoned' : ['confirmed', 'draft', 'confirmed', 'failed', 'confirmed', 'cancelled', 'saved', 'pending'][$index % 8];
        $place = $service->destination;
        $isGuest = $state === 'draft' && $index % 2 === 1;
        $people = $index % 5 === 0 ? 1 : 2;
        $night = $option && $service->pricing_type === 'night';
        $trip = $this->records->create('trips', [
            'user_id' => $isGuest ? null : $tourist, 'guest_token' => $isGuest ? hash('sha256', Str::random(48)) : null,
            'title' => $place->name.' · '.$day->format('d M'), 'start_date' => $day->toDateString(),
            'end_date' => $night ? $day->addDay()->toDateString() : $day->toDateString(),
            'starting_location' => $index % 2 ? 'Amman' : $place->governorate, 'budget' => 180 + 10 * ($index % 8),
            'travelers_count' => $people, 'trip_type' => ['road_trip', 'family_trip', 'weekend_escape', 'solo_adventure', 'cultural_tour'][$index % 5],
            'needs_guide' => $index % 3 === 0, 'guide_with_vehicle' => $index % 6 === 0,
            'preferred_language' => $index % 2 ? 'English' : 'Arabic',
            'accommodation_type' => ['any', 'hotel', 'camp', 'guesthouse'][$index % 4],
            'food_preferences' => $index % 4 === 0 ? 'Vegetarian options preferred' : null,
            'transportation_required' => $index % 3 === 0, 'planning_type' => $index % 2 ? 'manual' : 'ai',
            'status' => $option && $state === 'confirmed' ? 'booked' : ($state === 'draft' ? 'draft' : 'saved'),
        ]);
        $this->records->create('trip_interests', ['trip_id' => $trip, 'interest' => ['history', 'nature', 'adventure', 'culture'][$index % 4]]);
        $this->records->create('trip_items', [
            'trip_id' => $trip, 'destination_id' => $place->id, 'day_number' => 1, 'title' => $place->name,
            'item_type' => 'destination', 'estimated_cost' => (float) $place->entry_fee * $people, 'sort_order' => 1,
        ]);
        if ($index % 3 === 0) {
            $this->records->create('trip_items', [
                'trip_id' => $trip, 'day_number' => 1, 'title' => 'Local transport budget', 'item_type' => 'expense',
                'estimated_cost' => 12 + $index % 6, 'sort_order' => 3, 'notes' => 'Budget allowance for the traveler.',
            ]);
        }
        if ($option) {
            $quote = app(AvailabilityCalendar::class)->quote($service, [
                'start_at' => $option['start_at'], 'participants_count' => $people, 'resource_id' => $option['resource_id'],
            ]);
            $item = $this->records->create('trip_items', [
                'trip_id' => $trip, 'destination_id' => $place->id, 'service_id' => $service->id, 'resource_id' => $quote['resource_id'],
                'day_number' => 1, 'title' => $service->name, 'item_type' => 'service', 'start_at' => $quote['start_at'],
                'end_at' => $quote['end_at'], 'estimated_cost' => $quote['total_price'], 'sort_order' => 2,
            ]);
            if (! in_array($state, ['draft', 'saved'], true)) {
                $reference = 'DEMO-MONTH-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
                $this->commerce($reference, $tourist, $service, $quote, $state, $trip, $item, providerCancellation: $index % 16 === 13);
            }
        }
        $this->community($index, $tourist, $service, $trip);
    }

    private function commerce(string $key, int $tourist, Service $service, array $quote, string $state, ?int $trip = null, ?int $item = null,
        ?string $settlement = null, bool $providerCancellation = false, ?int $replacementFor = null): ?int
    {
        $paid = ! in_array($state, ['failed', 'pending', 'abandoned'], true);
        $start = $quote['start_at'];
        $end = $quote['end_at'];
        $at = $state === 'completed' ? $start->subHour() : $this->now;
        $price = (float) $quote['total_price'];
        $order = $this->records->create('bookings', [
            'user_id' => $tourist, 'trip_id' => $trip, 'record_type' => 'order',
            'booking_number' => $key.'-ORDER', 'invoice_number' => $paid ? $key.'-INVOICE' : null,
            'idempotency_key' => hash('sha256', $key), 'total_price' => $price,
            'status' => match ($state) { 'pending', 'failed', 'cancelled' => $state, 'abandoned' => 'cancelled', default => 'paid' },
            'confirmed_at' => $paid ? $at : null,
        ], $at);
        $this->ledger($order, $key.'-PAYMENT', 'payment', 'tourist', 'booking_funds', $price,
            $paid ? 'succeeded' : ($state === 'abandoned' ? 'cancelled' : $state), $at, [
                'user_id' => $tourist, 'reason' => $state === 'abandoned' ? 'Traveler abandoned the payment before authorization.' : null,
            ]);
        if (! $paid) {
            return null;
        }

        $booking = $this->records->create('bookings', $quote + [
            'parent_id' => $order, 'user_id' => $tourist, 'trip_id' => $trip, 'trip_item_id' => $item,
            'replacement_for_id' => $replacementFor,
            'record_type' => 'booking', 'booking_number' => $key.'-BOOKING', 'status' => $state,
            'settlement_status' => $settlement ?? ($state === 'cancelled' ? 'cancelled' : 'pending'),
            'objection_deadline' => $end->addDays(30), 'settlement_due_at' => $end->addDays(30),
            'confirmed_at' => $at, 'completed_at' => $state === 'completed' ? $end : null,
            'cancelled_at' => $state === 'cancelled' ? $at : null,
            'cancelled_by' => $state === 'cancelled' ? ($providerCancellation ? $service->provider->user_id : $tourist) : null,
            'cancellation_reason' => $state === 'cancelled' ? ($providerCancellation ? 'Provider could not staff the reservation.' : 'Traveler changed their itinerary.') : null,
        ], $at);
        $commission = round($price * (float) $quote['commission_rate'] / 100, 3);
        $provider = ['provider_id' => $service->provider_id];
        foreach (['provider' => $price - $commission, 'platform' => $commission] as $party => $amount) {
            $type = $party === 'provider' ? 'provider_earning' : 'platform_commission';
            $ledger = $this->ledger($booking, $key.'-'.$type, $type, 'booking_funds', $party, $amount, 'recorded', $at, $provider);
            if ($state === 'cancelled') {
                $this->ledger($booking, $key.'-'.$party.'-REVERSAL', 'refund_adjustment', $party, 'tourist', $amount,
                    'recorded', $at, $provider + ['parent_id' => $ledger]);
            }
        }
        if ($state === 'cancelled') {
            $penalty = ! $providerCancellation && $start->getTimestamp() - $at->getTimestamp() < 172800 ? round($price * .15, 3) : 0;
            $refund = $this->ledger($booking, $key.'-REFUND', 'refund', 'booking_funds', 'tourist', $price - $penalty,
                'succeeded', $at, $provider + ['user_id' => $tourist]);
            if ($penalty > 0) {
                $this->ledger($booking, $key.'-PENALTY', 'cancellation_penalty', 'booking_funds', 'provider', $penalty,
                    'succeeded', $at, $provider + ['parent_id' => $refund, 'user_id' => $tourist]);
            }
            if ($providerCancellation) {
                $amount = round($price * .15, 3);
                $claim = $this->ledger($booking, $key.'-COMPENSATION', 'compensation', 'provider', 'tourist', $amount,
                    'outstanding', $at, $provider + ['user_id' => $tourist]);
                $this->ledger($booking, $key.'-ADVANCE', 'platform_advance', 'platform', 'tourist', $amount,
                    'succeeded', $at, $provider + ['parent_id' => $claim, 'user_id' => $tourist]);
            }
        }
        $this->records->create('notifications', [
            'user_id' => $tourist, 'type' => 'booking', 'title' => 'Booking '.ucfirst($state),
            'message' => $service->name, 'action_url' => route('checkout', $order, false),
            'read_at' => $state === 'completed' ? $this->now : null,
        ], $at);

        return $booking;
    }

    private function ledger(int $booking, string $reference, string $type, string $from, string $to, ?float $amount, string $status, CarbonImmutable $at, array $details = []): int
    {
        return $this->records->create('transactions', $details + [
            'booking_id' => $booking, 'reference' => $reference, 'transaction_type' => $type,
            'source_party' => $from, 'beneficiary_party' => $to, 'amount' => $amount, 'status' => $status,
            'processed_at' => in_array($status, ['pending', 'submitted', 'outstanding'], true) ? null : $at,
        ], $at);
    }

    private function completedExamples(Service $service, array $tourists): void
    {
        foreach (['submitted' => 'pending', 'approved' => 'published', 'rejected' => 'hidden'] as $objection => $visibility) {
            $i = array_search($objection, ['submitted', 'approved', 'rejected'], true);
            $start = $this->today->setTime(7, 0);
            if ($start->addMinutes($service->duration_minutes)->greaterThan($this->now)) {
                $start = $start->subDay();
            }
            $price = (float) $service->price;
            $quote = [
                'service_id' => $service->id, 'service_name' => $service->name, 'participants_count' => 1, 'quantity' => 1,
                'start_at' => $start, 'end_at' => $start->addMinutes($service->duration_minutes),
                'unit_price' => $price, 'resource_price' => 0, 'total_price' => $price, 'commission_rate' => $service->category->commission_rate,
            ];
            $key = 'DEMO-MONTH-REVIEW-'.($i + 1);
            $booking = $this->commerce($key, $tourists[$i], $service, $quote, 'completed', settlement: $objection === 'submitted' ? 'frozen' : 'pending');
            $this->records->create('reviews', [
                'booking_id' => $booking, 'rating' => [3, 4, 2][$i], 'status' => $visibility,
                'comment' => ['Clear instructions and a friendly crew.', 'The team explained the route well. The first stop took longer than expected.', 'Meeting-point directions could be clearer.'][$i],
            ], $this->now);
            $id = $this->ledger($booking, $key.'-OBJECTION', 'objection', 'tourist', 'booking_funds',
                $objection === 'approved' ? round($price * .25, 3) : null, $objection, $this->now, [
                    'user_id' => $tourists[$i], 'provider_id' => $service->provider_id,
                    'reason' => 'The itinerary changed after check-in.', 'refund_rate' => $objection === 'approved' ? 25 : null,
                    'reviewed_by' => $objection === 'submitted' ? null : $this->admin,
                    'reviewed_at' => $objection === 'submitted' ? null : $this->now,
                    'admin_response' => match ($objection) { 'approved' => 'Partial refund approved for the omitted stop.', 'rejected' => 'The published route was provided.', default => null },
                    'evidence_path' => 'objection-evidence/demo-application.pdf',
                ]);
            if ($objection === 'approved') {
                $refund = round($price * .25, 3);
                $details = ['parent_id' => $id, 'user_id' => $tourists[$i], 'provider_id' => $service->provider_id];
                $this->ledger($booking, $key.'-REFUND', 'refund', 'booking_funds', 'tourist', $refund, 'succeeded', $this->now, $details);
                $commission = round($refund * (float) $service->category->commission_rate / 100, 3);
                $this->ledger($booking, $key.'-PLATFORM-ADJUSTMENT', 'refund_adjustment', 'platform', 'tourist', $commission, 'recorded', $this->now, $details);
                $this->ledger($booking, $key.'-PROVIDER-ADJUSTMENT', 'refund_adjustment', 'provider', 'tourist', $refund - $commission, 'recorded', $this->now, $details);
            }
        }
    }

    private function community(int $index, int $tourist, Service $service, int $trip): void
    {
        $place = $service->destination;
        $type = ['question', 'experience', 'discussion', 'promotional'][$index % 4];
        $post = $this->records->create('posts', [
            'user_id' => $type === 'promotional' ? $service->provider->user_id : $tourist,
            'destination_id' => $place->id, 'provider_id' => $type === 'promotional' ? $service->provider_id : null,
            'post_type' => $type, 'status' => ['published', 'published', 'pending', 'hidden', 'published'][$index % 5],
            'content' => match ($type) {
                'question' => 'What is the easiest meeting point for a first visit to '.$place->name.'?',
                'experience' => 'I saved '.$service->name.' in my itinerary. The location details made it easier to plan the day.',
                'discussion' => 'What would you pair with a visit to '.$place->name.' on a short itinerary?',
                default => 'Planning time in '.$place->name.'? Check the catalog for opening times and party sizes.',
            },
        ]);
        if ($index % 5 === 0) {
            $this->records->create('posts', [
                'user_id' => $service->provider->user_id, 'parent_id' => $post, 'destination_id' => $place->id,
                'provider_id' => $service->provider_id, 'post_type' => 'discussion',
                'content' => 'The meeting point and arrival instructions are listed in the service details.',
            ]);
            $this->records->create('reactions', ['user_id' => $service->provider->user_id, 'post_id' => $post, 'reaction_type' => 'helpful']);
        }
        $target = [['destination_id' => $place->id], ['service_id' => $service->id], ['provider_id' => $service->provider_id]][$index % 3];
        if (! DB::table('favorites')->where(['user_id' => $tourist] + $target)->exists()) {
            $this->records->create('favorites', ['user_id' => $tourist] + $target);
        }
        $this->records->create('notifications', [
            'user_id' => $tourist, 'type' => 'trip', 'title' => 'Itinerary ready', 'message' => 'Your plan for '.$place->name.' is available.',
            'action_url' => route('planner', $trip, false), 'read_at' => $index % 2 ? $this->now : null,
        ]);
    }

    private function settlementExamples(Collection $services, AvailabilityCalendar $calendar, int $tourist): void
    {
        $recent = $services->firstWhere('service_type', 'activity');
        $day = $this->today->addDay();
        $option = $calendar->tripOptions($recent, $day, 1, 1, $day, static fn () => true)[0] ?? null;
        if ($option) {
            $quote = $calendar->quote($recent, ['start_at' => $option['start_at'], 'participants_count' => 1]);
            $this->commerce('DEMO-MONTH-LATE-CANCEL', $tourist, $recent, $quote, 'cancelled');
        }

        $debt = DB::table('transactions')->where('transaction_type', 'compensation')->orderBy('id')->first();
        if (! $debt) {
            return;
        }
        $former = DB::table('bookings')->find($debt->booking_id);
        $service = $services->firstWhere('id', $former->service_id);
        $quote = array_intersect_key((array) $former, array_flip([
            'service_id', 'service_name', 'resource_id', 'resource_name', 'participants_count', 'quantity',
            'unit_price', 'resource_price', 'total_price', 'commission_rate',
        ]));
        $quote['start_at'] = CarbonImmutable::parse($former->start_at)->subDays(70);
        $quote['end_at'] = CarbonImmutable::parse($former->end_at)->subDays(70);
        $this->commerce('DEMO-MONTH-PAST-SETTLEMENT', $tourist, $service, $quote, 'completed');
        app(BookingService::class)->completeAndSettle();
        for ($offset = 1; $offset < 5; $offset++) {
            $replacementDay = CarbonImmutable::parse($former->start_at)->startOfDay()->addDays($offset);
            $option = $calendar->tripOptions($service, $replacementDay, $former->participants_count, 1,
                $this->today->addDays(29), static fn () => true)[0] ?? null;
            if ($option) {
                $quote = $calendar->quote($service, [
                    'start_at' => $option['start_at'], 'participants_count' => $former->participants_count, 'resource_id' => $option['resource_id'],
                ]);
                $this->commerce('DEMO-MONTH-REPLACEMENT', $former->user_id, $service, $quote, 'confirmed', replacementFor: $former->id);
                break;
            }
        }
    }

    private function catalogPhotos(): void
    {
        $catalog = json_decode(file_get_contents(__DIR__.'/catalog.json'), true, flags: JSON_THROW_ON_ERROR);
        $files = [
            'petra' => 'demo/petra.jpg', 'wadi-rum' => 'demo/wadi-rum.jpg', 'dead-sea' => 'demo/dead-sea.jpg',
            'petra-guesthouse' => 'demo/petra-stay.jpg', 'salt-shore' => 'demo/dead-sea-stay.jpg',
            'aqaba' => 'demo/aqaba-snorkel.jpg', 'aqaba-snorkel' => 'aqaba.webp', 'jerash-walk' => 'demo/jerash-walk.jpg',
            'rum-jeep' => 'demo/rum-jeep.jpg', 'rum-walk' => 'demo/rum-walk.jpg',
        ];
        DB::table('media')->delete();
        foreach (['destinations' => 'destination_id', 'services' => 'service_id'] as $table => $foreign) {
            foreach ($catalog[$table] as $row) {
                $name = $files[$row['id']] ?? $row['image'] ?? null;
                if (! $name || ! is_file(public_path('jordan/assets/'.$name))) {
                    throw new RuntimeException('Missing demo photograph for '.$row['name'].'.');
                }
                $id = DB::table($table)->where('name', $row['name'])->value('id');
                $this->records->create('media', [$foreign => $id, 'image_path' => 'jordan/assets/'.$name, 'is_primary' => true]);
            }
        }
    }

    private function supportingData(int $tourist): void
    {
        $service = Service::where('service_type', 'camp')->firstOrFail();
        $place = $service->destination;
        $category = DB::table('categories')->where('type', 'provider')->where('name', 'Accommodation host')->value('id');
        DB::table('provider_profiles')->where('id', $service->provider_id)->update([
            'category_id' => $category, 'address' => 'Wadi Rum Village, Aqaba Governorate',
            'latitude' => $place->latitude, 'longitude' => $place->longitude, 'contact_phone' => '+12025550121',
            'contact_email' => 'reservations@desert-camp.example.test',
            'website_url' => 'https://desert-camp.example.test', 'menu_url' => 'https://desert-camp.example.test/menu',
        ]);
        DB::table('users')->where('id', $tourist)->update([
            'phone' => '+12025550122', 'remember_token' => Str::random(60),
        ]);
        DB::table('destinations')->where('name', 'Petra')->update([
            'address' => 'Petra Visitor Centre, Tourism Street, Wadi Musa', 'official_url' => 'https://visitpetra.jo/en',
        ]);
        $this->records->create('categories', [
            'parent_id' => DB::table('categories')->where('type', 'service')->where('name', 'Accommodation')->value('id'),
            'name' => 'Seasonal tent stays', 'type' => 'service', 'description' => 'Archived seasonal accommodation classification.',
            'image' => 'jordan/assets/camp.webp', 'commission_rate' => 12, 'is_active' => false, 'is_deleted' => true,
        ]);
        DB::table('provider_profiles')->where('verification_status', 'approved')->update([
            'license_path' => 'provider-licenses/demo-application.pdf', 'reviewed_by' => $this->admin, 'reviewed_at' => $this->now,
        ]);
        DatabaseUploads::write('provider-licenses/demo-application.pdf', 'application/pdf', $this->samplePdf('Sample provider application - demo only'));
        DatabaseUploads::write('objection-evidence/demo-application.pdf', 'application/pdf', $this->samplePdf('Sample itinerary change - demo only'));
        foreach (['community-petra.jpg' => 'Petra', 'ajloun-meal.jpg' => 'Ajloun'] as $file => $destination) {
            $place = DB::table('destinations')->where('name', $destination)->value('id');
            $post = $this->records->create('posts', [
                'user_id' => $tourist, 'destination_id' => $place, 'post_type' => 'experience',
                'content' => $destination === 'Petra' ? 'A view from the end of the Siq.' : 'A breakfast plate from Ajloun.',
            ]);
            $path = 'community/demo-'.$file;
            DatabaseUploads::write($path, 'image/jpeg', file_get_contents(public_path('jordan/assets/demo/'.$file)));
            $this->records->create('media', ['post_id' => $post, 'image_path' => 'storage/'.$path, 'is_primary' => true]);
        }
        $this->records->create('availability', [
            'destination_id' => $service->destination_id, 'provider_id' => $service->provider_id, 'service_id' => $service->id,
            'resource_id' => $service->resources()->value('id'), 'availability_type' => 'specific_date',
            'available_date' => $this->today->addDays(16)->toDateString(), 'start_time' => '00:00', 'end_time' => '23:59',
            'is_available' => false, 'is_active' => false, 'is_deleted' => true,
        ]);
        $guide = Service::where('service_type', 'guide')->firstOrFail();
        $this->records->create('services', [
            'provider_id' => $guide->provider_id, 'destination_id' => $guide->destination_id, 'category_id' => $guide->category_id,
            'name' => 'Petra heritage introduction · archived', 'service_type' => 'guide', 'pricing_type' => 'hour',
            'booking_type' => 'appointment', 'price' => 28, 'duration_minutes' => 60, 'max_participants' => 4,
            'requirements' => 'Meet at the visitor centre.', 'status' => 'inactive',
        ]);
        $resource = DB::table('service_resources')->where('provider_id', $guide->provider_id)->where('resource_type', 'vehicle')->first();
        if ($resource) {
            DB::table('service_resources')->where('id', $resource->id)->update([
                'resource_number' => 'PV-01', 'description' => 'Air-conditioned vehicle for small groups.',
                'vehicle_brand' => 'Toyota', 'vehicle_model' => 'Hiace', 'vehicle_year' => 2022,
                'luggage_capacity' => 4, 'has_air_conditioning' => true,
            ]);
        }
        $this->records->create('service_resources', [
            'provider_id' => $service->provider_id, 'service_id' => $service->id, 'name' => 'Spare courtyard tent',
            'resource_type' => 'tent', 'resource_number' => 'T-SPARE', 'description' => 'Temporarily out of service for maintenance.',
            'beds_count' => 2, 'capacity' => 2, 'price' => 35, 'price_mode' => 'replaces', 'status' => 'inactive',
        ]);
        foreach ([
            'camp-exterior.jpg' => ['provider_id' => $service->provider_id],
            'camp-interior.jpg' => ['resource_id' => $service->resources()->where('status', 'active')->value('id')],
        ] as $file => $owner) {
            if (is_file(public_path('jordan/assets/demo/'.$file))) {
                $this->records->create('media', $owner + ['image_path' => 'jordan/assets/demo/'.$file, 'is_primary' => true]);
            }
        }
        $this->runtimeFixtures($tourist);
    }

    private function expandCoverage(): void
    {
        if (DB::table('bookings')->where('booking_number', 'DEMO-COVERAGE-umm-qais-01-ORDER')->exists()) {
            return;
        }
        $history = DB::table('categories')->where('name', 'History')->where('type', 'destination')->value('id');
        foreach ([
            ['Umm Qais', 'Irbid', 32.6557, 35.6836, 'The ruins of ancient Gadara overlook the Jordan Valley.', 'umm-qais'],
            ['Karak Castle', 'Karak', 31.1808, 35.7016, 'The hilltop fortress overlooks the old town and the surrounding valleys.', 'karak'],
        ] as [$name, $region, $latitude, $longitude, $description, $slug]) {
            $id = DB::table('destinations')->where('name', $name)->where('governorate', $region)->value('id');
            if (! $id) {
                $id = $this->records->create('destinations', [
                    'name' => $name, 'governorate' => $region, 'latitude' => $latitude, 'longitude' => $longitude,
                    'description' => $description, 'category_id' => $history, 'created_by' => $this->admin, 'recommended_duration' => 120,
                ]);
                $this->attachCoveragePhoto($slug, ['destination_id' => $id]);
            }
        }

        $calendar = app(AvailabilityCalendar::class);
        $activity = DB::table('categories')->where('name', 'Activity')->where('type', 'service')->value('id');
        $operator = DB::table('categories')->where('name', 'Activity operator')->where('type', 'provider')->value('id');
        foreach ([
            'Petra' => ['petra', 'Wadi Musa viewpoints'],
            'Wadi Rum' => ['wadi-rum', 'Desert visitor centre and viewpoints'],
            'Dead Sea' => ['dead-sea', 'Dead Sea shore and viewpoints'],
            'Jerash' => ['jerash', 'Gerasa heritage circuit'],
            'Amman' => ['amman', 'Amman Citadel and downtown circuit'],
            'Aqaba' => ['aqaba', 'Aqaba waterfront and historic Ayla'],
            'Ajloun' => ['ajloun', 'Ajloun castle and forest viewpoints'],
            'Dana Biosphere Reserve' => ['dana', 'Dana village and reserve viewpoints'],
            'Umm Qais' => ['umm-qais', 'Gadara and the northern overlooks'],
            'Karak Castle' => ['karak', 'Karak old town and castle viewpoints'],
        ] as $name => [$slug, $title]) {
            $place = DB::table('destinations')->where('name', $name)->first();
            $email = 'explorer-'.$slug.'@demo.example.test';
            $tourist = $this->coverageUser($email, 'tourist', 'Traveler', $place->governorate);
            $owner = $this->coverageUser('operator-'.$slug.'@demo.example.test', 'provider', 'Local operator', $place->governorate);
            $path = 'provider-licenses/demo-coverage-'.$slug.'.pdf';
            $pdf = $this->samplePdf('Sample operator application for '.$slug);
            $split = strpos($pdf, 'xref');
            $this->records->create('uploaded_files', ['path' => $path, 'mime_type' => 'application/pdf', 'contents' => substr($pdf, 0, $split)]);
            $this->records->create('uploaded_file_chunks', ['path' => $path, 'position' => 0, 'contents' => substr($pdf, $split)]);
            $provider = $this->records->create('provider_profiles', [
                'user_id' => $owner, 'category_id' => $operator, 'provider_type' => 'business', 'business_name' => $name.' Day Tours (demo)',
                'description' => 'Prebooked small-group transfers between local sites and public viewpoints.',
                'governorate' => $place->governorate, 'license_number' => 'SAMPLE-COVERAGE-'.strtoupper($slug), 'license_path' => $path,
                'license_expiry_date' => $this->today->addYear()->toDateString(), 'verification_status' => 'approved',
                'reviewed_by' => $this->admin, 'reviewed_at' => $this->now, 'contact_email' => 'operator-'.$slug.'@demo.example.test',
            ]);
            $this->records->create('provider_destinations', ['provider_id' => $provider, 'destination_id' => $place->id]);
            foreach (['Arabic', 'English'] as $language) {
                $this->records->create('provider_languages', ['provider_id' => $provider, 'language_code' => $language]);
            }
            $id = $this->records->create('services', [
                'provider_id' => $provider, 'category_id' => $activity, 'destination_id' => $place->id,
                'name' => $title.' · small-group shuttle', 'description' => 'A driver meets you at the listed destination and takes you between nearby stops.',
                'service_type' => 'activity', 'booking_type' => 'resource', 'pricing_type' => 'group',
                'price' => 45, 'duration_minutes' => 120, 'max_participants' => 6, 'requirements' => 'Bring walking shoes and water.',
            ]);
            $service = Service::with(['provider.user', 'category'])->findOrFail($id);
            $resource = $this->records->create('service_resources', [
                'provider_id' => $provider, 'service_id' => $id, 'resource_type' => 'vehicle', 'name' => 'Six-seat shuttle',
                'resource_number' => strtoupper($slug).'-V1', 'capacity' => 6, 'price' => 0, 'price_mode' => 'adds',
                'vehicle_brand' => 'Toyota', 'vehicle_model' => 'Hiace', 'vehicle_year' => 2022, 'luggage_capacity' => 4, 'has_air_conditioning' => true,
            ]);
            if ($slug !== 'dana') {
                $this->attachCoveragePhoto('visits-'.$slug, ['service_id' => $id]);
            }
            for ($number = 1; $number <= 10; $number++) {
                $day = $this->today->addDays(9 + $number);
                $this->records->create('availability', [
                    'destination_id' => $place->id, 'provider_id' => $provider, 'service_id' => $id, 'resource_id' => $resource,
                    'availability_type' => 'specific_date', 'available_date' => $day->toDateString(),
                    'start_time' => '08:00', 'end_time' => '17:00', 'capacity' => 6,
                ]);
                $quote = $calendar->quote($service, ['start_at' => $day->setTime(10, 0), 'participants_count' => 2, 'resource_id' => $resource]);
                $this->coverageTrip($place, $tourist, $service, $quote, $slug, $number);
            }
            $this->coverageReview($service, $tourist, $resource, $slug);
            $this->runtimeFixtures($tourist, $slug, $email);
        }
    }

    private function coverageUser(string $email, string $role, string $first, string $last): int
    {
        return $this->records->create('users', [
            'email' => $email, 'role' => $role, 'first_name' => $first, 'last_name' => $last, 'nationality' => 'Jordanian',
            'password' => Hash::make(Str::random(32)), 'status' => 'active', 'email_verified_at' => $this->today,
        ]);
    }

    private function coverageTrip(object $place, int $tourist, Service $service, array $quote, string $slug, int $number): void
    {
        $date = $quote['start_at']->toDateString();
        $trip = $this->records->create('trips', [
            'user_id' => $tourist, 'title' => $place->name.' visit · group '.$number, 'travelers_count' => 2,
            'start_date' => $date, 'end_date' => $date, 'planning_type' => 'manual', 'status' => 'booked',
            'starting_location' => $place->governorate, 'budget' => 120, 'trip_type' => 'weekend_escape',
        ]);
        $this->records->create('trip_interests', ['trip_id' => $trip, 'interest' => 'culture']);
        $this->records->create('trip_items', [
            'trip_id' => $trip, 'destination_id' => $place->id, 'title' => $place->name, 'day_number' => 1,
            'item_type' => 'destination', 'estimated_cost' => (float) $place->entry_fee * 2, 'sort_order' => 1,
        ]);
        $item = $this->records->create('trip_items', [
            'trip_id' => $trip, 'destination_id' => $place->id, 'service_id' => $service->id, 'resource_id' => $quote['resource_id'],
            'title' => $service->name, 'day_number' => 1, 'item_type' => 'service', 'estimated_cost' => $quote['total_price'],
            'sort_order' => 2, 'start_at' => $quote['start_at'], 'end_at' => $quote['end_at'],
        ]);
        $reference = 'DEMO-COVERAGE-'.$slug.'-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT);
        $this->commerce($reference, $tourist, $service, $quote, 'confirmed', $trip, $item);
    }

    private function coverageReview(Service $service, int $tourist, int $resource, string $slug): void
    {
        $start = $this->today->subDay()->setTime(10, 0);
        $booking = $this->commerce('DEMO-COVERAGE-'.$slug.'-REVIEW', $tourist, $service, [
            'service_id' => $service->id, 'service_name' => $service->name, 'resource_id' => $resource, 'resource_name' => 'Six-seat shuttle',
            'start_at' => $start, 'end_at' => $start->addHours(2), 'participants_count' => 2, 'quantity' => 1,
            'unit_price' => 45, 'total_price' => 45, 'resource_price' => 0, 'commission_rate' => $service->category->commission_rate,
        ], 'completed');
        $this->records->create('reviews', [
            'booking_id' => $booking, 'rating' => 4, 'status' => 'published',
            'comment' => 'Pickup was on time and the route gave us enough time to explore '.$service->destination->name.'.',
        ], $this->now);
        $post = $this->records->create('posts', [
            'user_id' => $tourist, 'provider_id' => $service->provider_id, 'destination_id' => $service->destination_id,
            'post_type' => 'experience', 'content' => 'A short report from '.$service->destination->name.' after the shuttle circuit.',
        ]);
        $this->records->create('reactions', ['post_id' => $post, 'user_id' => $service->provider->user_id, 'reaction_type' => 'helpful']);
    }

    private function attachCoveragePhoto(string $file, array $owner): void
    {
        $path = 'jordan/assets/demo/'.$file.'.jpg';
        if (is_file(public_path($path))) {
            $this->records->create('media', $owner + ['image_path' => $path, 'is_primary' => true]);
        }
    }

    private function runtimeFixtures(int $tourist, string $suffix = 'base', ?string $email = null): void
    {
        $expired = $this->today->subDays(2);
        $this->records->create('sessions', [
            'id' => Str::random(40), 'user_id' => $tourist, 'ip_address' => '192.0.2.12',
            'user_agent' => 'Jordan Tourism demo fixture', 'payload' => base64_encode(serialize([])), 'last_activity' => $expired->timestamp,
        ]);
        $this->records->create('password_reset_tokens', [
            'email' => $email ?? self::ACCOUNTS['tourist'][0], 'token' => Hash::make(Str::random(64)), 'created_at' => $expired,
        ]);
        $this->records->create('personal_access_tokens', [
            'tokenable_type' => User::class, 'tokenable_id' => $tourist, 'name' => 'Expired demo client',
            'token' => hash('sha256', Str::random(64)), 'abilities' => '[]', 'last_used_at' => $expired->subDay(), 'expires_at' => $expired,
        ], $expired);
        $this->records->create('cache', ['key' => 'demo:expired:'.$suffix, 'value' => serialize('demo fixture'), 'expiration' => $expired->timestamp]);
        $this->records->create('cache_locks', ['key' => 'demo:expired-lock:'.$suffix, 'owner' => Str::random(20), 'expiration' => $expired->timestamp]);
        $queue = 'demo-fixtures';
        $id = (string) Str::uuid();
        $payload = json_encode([
            'uuid' => $id, 'displayName' => DemoFixtureJob::class, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
            'data' => ['commandName' => DemoFixtureJob::class, 'command' => serialize(new DemoFixtureJob)],
        ], JSON_THROW_ON_ERROR);
        $this->records->create('jobs', [
            'queue' => $queue, 'payload' => $payload, 'attempts' => 1, 'reserved_at' => $expired->timestamp,
            'available_at' => $this->today->addDays(29)->timestamp, 'created_at' => $this->today->timestamp,
        ]);
        $this->records->create('failed_jobs', [
            'uuid' => $id, 'connection' => 'database', 'queue' => $queue, 'payload' => $payload,
            'exception' => 'Historical demo fixture: sample worker timeout.', 'failed_at' => $this->now,
        ]);
        $this->records->create('job_batches', [
            'id' => (string) Str::uuid(), 'name' => 'Historical demo import', 'total_jobs' => 1, 'pending_jobs' => 0,
            'failed_jobs' => 1, 'failed_job_ids' => json_encode([$id], JSON_THROW_ON_ERROR), 'options' => serialize([]),
            'created_at' => $this->today->timestamp, 'finished_at' => $this->now->timestamp, 'cancelled_at' => $this->now->timestamp,
        ]);
    }

    private function samplePdf(string $label): string
    {
        $stream = "BT /F1 14 Tf 45 760 Td ($label) Tj ET\n";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Count 1 /Kids [3 0 R] >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream',
        ];
        $pdf = "%PDF-1.4\n";
        $entries = "0000000000 65535 f \n";
        foreach ($objects as $index => $object) {
            $entries .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);

        return $pdf."xref\n0 6\n".$entries."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}
