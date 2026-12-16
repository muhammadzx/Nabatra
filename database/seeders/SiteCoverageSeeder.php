<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Database\Factories\DemoTableFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/** Additive local fixtures. Existing rows, credentials and file uploads are never replaced. */
final class SiteCoverageSeeder extends Seeder
{
    private DemoTableFactory $factory;

    private CarbonImmutable $now;

    private array $ids = [];

    private array $people;

    private int $admin;

    private array $photos = [];

    public function run(bool $preview = false): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('Local demo databases only.');
        }
        $this->now = CarbonImmutable::now('Asia/Amman')->startOfSecond();
        $this->factory = new DemoTableFactory($this->now);
        $path = storage_path('app/private/site-coverage-'.md5(DB::getDatabaseName()).'.json');
        File::ensureDirectoryExists(dirname($path));
        if ($preview && ! DB::transactionLevel()) {
            throw new RuntimeException('A preview requires an outer rollback transaction.');
        }
        DB::transaction(function () use ($path, $preview) {
            $this->admin = (int) DB::table('users')->where('email', DemoMonthSeeder::ACCOUNTS['admin'][0])->lockForUpdate()->firstOrFail()->id;
            if (is_file($path) || DB::table('bookings')->where('booking_number', 'like', 'QA26-%')->exists()) {
                throw new RuntimeException('Coverage batch already present. No changes made.');
            }
            $this->people = DB::table('users')->where('role', 'tourist')->where('status', 'active')
                ->where('email', 'like', '%@demo.example.test')->orderByRaw('email = ? desc', [DemoMonthSeeder::ACCOUNTS['tourist'][0]])
                ->orderBy('id')->limit(8)->pluck('id')->all();
            if (count($this->people) < 8) {
                throw new RuntimeException('Expected the local demo travelers.');
            }
            $providers = DB::table('provider_profiles as p')->join('users as u', 'u.id', 'p.user_id')
                ->whereIn('u.email', ['provider@demo.example.test', 'petra-inn@catalog.example.test', 'balqa-stay@catalog.example.test',
                    'amman-table@catalog.example.test', 'guide-lina@catalog.example.test', 'aqaba-divers@catalog.example.test',
                    'jerash-walks@catalog.example.test', 'rum-trails@catalog.example.test'])
                ->where('p.verification_status', 'approved')->orderBy('p.id')->get(['p.*']);
            if ($providers->count() !== 8) {
                throw new RuntimeException('Expected eight approved local demo providers.');
            }
            foreach ($providers as $index => $provider) {
                $this->inventory($provider, $index);
                $this->inbox($provider->user_id, 'provider');
            }
            $this->tripsAndPosts();
            $this->applications();
            $this->inbox($this->admin, 'admin');
            foreach ($this->people as $person) {
                $this->inbox($person, 'account');
            }
            $manifest = ['database' => DB::getDatabaseName(), 'created' => $this->now, 'ids' => $this->ids];
            if ($preview) {
                return;
            }
            if (! File::put($path, json_encode($manifest, JSON_THROW_ON_ERROR), true)) {
                throw new RuntimeException('Could not record fixture IDs.');
            }
        });
        $this->command?->info(json_encode(array_map('count', $this->ids)).' '.$path);
    }

    private function add(string $table, array $data, ?CarbonImmutable $at = null): int
    {
        $id = $this->factory->create($table, $data, $at ?? $this->now);
        $this->ids[$table][] = $id;

        return $id;
    }

    private function copy(string $table, object $source, array $changes): int
    {
        return $this->add($table, $changes + array_diff_key((array) $source, array_flip(['id', 'created_at', 'updated_at'])));
    }

    private function inventory(object $p, int $index): void
    {
        $base = DB::table('services')->where('provider_id', $p->id)->whereNull('deleted_at')->where('status', 'active')->orderBy('id')->firstOrFail();
        $photo = DB::table('media')->where('service_id', $base->id)->value('image_path');
        $this->photos[] = $photo;
        $rules = DB::table('availability')->where('service_id', $base->id)->where('availability_type', 'recurring')
            ->where('is_active', 1)->where('is_deleted', 0)->whereNull('resource_id')->get();
        $unit = DB::table('service_resources')->where('service_id', $base->id)->where('status', 'active')->first();
        $rate = DB::table('categories')->where('id', $base->category_id)->value('commission_rate');
        $names = match ($base->service_type) {
            'hotel','guesthouse' => ['Courtyard Room', 'Panorama Suite', 'Family Apartment', 'Twin Room'],
            'camp' => ['Dune Tent', 'Stargazing Dome', 'Family Tent', 'Valley Cabin'],
            'restaurant' => ['Garden Lunch', 'Sunset Dinner', 'Family Table', 'Tasting Menu'],
            'guide' => ['Heritage Walk', 'Hidden Trails', 'Local Stories', 'Photography Tour'],
            default => ['Discovery Tour', 'Private Experience', 'Family Adventure', 'Scenic Excursion'],
        };
        $inventory = [];
        for ($i = 0; $i < 18; $i++) {
            $price = max(8, (float) $base->price) + $i * 1.25;
            $name = $names[$i % 4].' · '.['Classic', 'Premium', 'Signature', 'Explorer', 'Seasonal'][intdiv($i, 4)].' QA';
            $sid = $this->copy('services', $base, ['name' => $name, 'price' => $price, 'status' => $i < 15 ? 'active' : 'inactive',
                'description' => "{$p->business_name} — $name. ".$base->description]);
            if ($photo && $i !== 14) {
                $this->add('media', ['service_id' => $sid, 'image_path' => $photo, 'is_primary' => 1, 'sort_order' => 0]);
            }
            foreach ($rules as $rule) {
                $this->copy('availability', $rule, ['service_id' => $sid]);
            }
            $resource = null;
            if ($unit) {
                $resource = $this->copy('service_resources', $unit, ['service_id' => $sid, 'resource_number' => 'QA-'.(101 + $i),
                    'name' => ucfirst($unit->resource_type).' QA-'.(101 + $i), 'price' => $price, 'status' => $i === 17 ? 'inactive' : 'active']);
            }
            if ($i < 7) {
                $this->add('availability', ['provider_id' => $p->id, 'service_id' => $sid, 'destination_id' => $base->destination_id, 'resource_id' => $resource,
                    'availability_type' => 'specific_date', 'available_date' => $this->now->addDays(40 + $i)->toDateString(),
                    'start_time' => '00:00:00', 'end_time' => '23:59:00', 'is_available' => 0, 'is_active' => 1, 'is_deleted' => 0,
                    'block_reason' => ['Maintenance', 'Staff training', 'Private event'][$i % 3]]);
            }
            $inventory[] = [$sid, $name, $resource, $price];
        }
        for ($i = 0; $i < 84; $i++) {
            $state = match (true) {
                $i < 42 => 'completed',$i < 58 => 'confirmed',$i < 70 => 'pending',default => 'cancelled'
            };
            $offset = match ($state) {
                'completed' => $i < 18 ? -2 - $i : -35 - ($i - 18) * 6,'confirmed' => $i - 41,'pending' => $i - 41,default => $i - 69
            };
            $start = $this->now->startOfDay()->addDays($offset)->setTimeFromTimeString($rules->first()?->start_time ?? '09:00');
            if ($state === 'cancelled' && $i % 2 && $i < 78) {
                $start = $start->subDays($offset);
            }
            if ($base->booking_type === 'full_day' && $state === 'confirmed') {
                while (DB::table('bookings')->join('services', 'services.id', '=', 'bookings.service_id')->where('services.provider_id', $p->id)
                    ->where('bookings.status', 'confirmed')->whereDate('start_at', $start->toDateString())->exists()) {
                    $start = $start->addDay();
                }
            }
            $person = $this->people[($i + $index) % 8];
            $this->reservation($base, $p, $inventory[$i % 15], $person, $start, $rate, $state, $i);
        }
    }

    private function reservation(object $base, object $p, array $service, int $user, CarbonImmutable $start, float $rate, string $state, int $i): void
    {
        [$sid,$name,$unit,$price] = $service;
        $key = "QA26-$sid-$i";
        $end = $start->addMinutes($base->duration_minutes ?: 60);
        $done = $state === 'completed';
        $cancel = $state === 'cancelled';
        $pending = $state === 'pending';
        $at = $done ? $start->subDays(3) : $this->now->subHours($i + 1);
        $late = $cancel && $i % 2 && $i < 78;
        $cancelledAt = $late ? $start->subHours(24) : $at->addHour();
        $trip = $item = null;
        if ($i >= 42 && $i < 50) {
            $trip = $this->add('trips', ['user_id' => $user, 'title' => $name.' · Booked', 'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(), 'starting_location' => $p->governorate, 'budget' => $price + 50, 'travelers_count' => 1,
                'planning_type' => 'manual', 'status' => 'booked', 'trip_type' => 'solo_adventure'], $at);
            $this->add('trip_items', ['trip_id' => $trip, 'destination_id' => $base->destination_id, 'item_type' => 'destination',
                'title' => DB::table('destinations')->where('id', $base->destination_id)->value('name'), 'sort_order' => 1, 'day_number' => 1, 'estimated_cost' => 0], $at);
            $item = $this->add('trip_items', ['trip_id' => $trip, 'destination_id' => $base->destination_id, 'service_id' => $sid,
                'resource_id' => $unit, 'title' => $name, 'item_type' => 'service', 'start_at' => $start, 'end_at' => $end, 'day_number' => 1,
                'estimated_cost' => $price, 'sort_order' => 2], $at);
        }
        $held = $done && $i < 6;
        $order = $this->add('bookings', ['user_id' => $user, 'trip_id' => $trip, 'booking_number' => $key.'-O', 'record_type' => 'order',
            'status' => $done ? 'completed' : ($state === 'confirmed' ? 'paid' : $state), 'total_price' => $price,
            'invoice_number' => $pending ? null : $key.'-INV', 'idempotency_key' => hash('sha256', $key),
            'confirmed_at' => $pending ? null : $at, 'completed_at' => $done ? $end : null], $at);
        $id = $this->add('bookings', ['parent_id' => $order, 'record_type' => 'booking', 'booking_number' => $key, 'user_id' => $user,
            'service_id' => $sid, 'service_name' => $name, 'resource_id' => $unit, 'resource_name' => $unit ? DB::table('service_resources')->where('id', $unit)->value('name') : null,
            'start_at' => $start, 'end_at' => $end, 'status' => $state, 'participants_count' => 1, 'quantity' => 1, 'unit_price' => $price,
            'resource_price' => 0, 'trip_id' => $trip, 'trip_item_id' => $item, 'total_price' => $price, 'commission_rate' => $rate, 'confirmed_at' => $pending ? null : $at,
            'completed_at' => $done ? $end : null, 'cancelled_at' => $cancel ? $cancelledAt : null, 'cancelled_by' => $cancel ? ($i % 2 ? $user : $p->user_id) : null,
            'cancellation_reason' => $cancel ? ($i % 2 ? 'Travel plans changed.' : 'Maintenance required.') : null,
            'settlement_status' => $cancel ? 'cancelled' : ($pending ? null : ($held ? 'frozen' : ($done && $i >= 18 ? 'settled' : 'pending'))),
            'settlement_due_at' => ($trip ? $end->endOfDay() : $end)->addDays(30), 'objection_deadline' => $end->addDays(30)], $at);
        $tx = function ($type, $from, $to, $value, $status, $time, $extra = []) use ($order, $user, $p, $id, $key) {
            $payment = $type === 'payment';

            return $this->add('transactions', $extra + ['booking_id' => $payment ? $order : $id, 'transaction_type' => $type,
                'provider_id' => $payment ? null : $p->id, 'user_id' => $payment || $from === 'tourist' || $to === 'tourist' ? $user : null,
                'reference' => $key.'-'.$type.'-'.$from, 'source_party' => $from, 'beneficiary_party' => $to, 'amount' => $value,
                'status' => $status, 'processed_at' => in_array($status, ['pending', 'submitted', 'outstanding']) ? null : $time], $time);
        };
        $tx('payment', 'tourist', 'booking_funds', $price, $pending ? 'pending' : 'succeeded', $at);
        if ($pending) {
            return;
        }
        $fee = round($price * $rate / 100, 3);
        $tx('provider_earning', 'booking_funds', 'provider', $price - $fee, 'recorded', $at);
        $tx('platform_commission', 'booking_funds', 'platform', $fee, 'recorded', $at);
        $time = $done ? $end->addHour() : $at->addHour();
        $claim = null;
        if ($done) {
            if ($i < 16) {
                $status = $held ? 'submitted' : ($i % 2 ? 'approved' : 'rejected');
                $approved = $status === 'approved';
                $claim = $tx('objection', 'tourist', 'booking_funds', $approved ? round($price * .25, 3) : null, $status, $time, [
                    'reason' => 'One of the advertised activities was unavailable.', 'refund_rate' => $approved ? 25 : null,
                    'reviewed_at' => $held ? null : $time, 'reviewed_by' => $held ? null : $this->admin,
                    'admin_response' => $held ? null : ($approved ? 'Partial refund approved.' : 'Service was delivered as scheduled.')]);
            }
            if ($i < 39) {
                $stars = [5, 4, 5, 3, 5, 2, 4, 5, 1, 5][$i % 10];
                $this->add('reviews', ['booking_id' => $id, 'rating' => $stars, 'status' => $i < 35 ? 'published' : ($i % 2 ? 'hidden' : 'pending'),
                    'comment' => [1 => 'The arrangements did not match the description.', 2 => 'We waited longer than expected and received little guidance.',
                        3 => 'Good experience, but the start time could be clearer.', 4 => 'Friendly staff and clear instructions. We would visit again.',
                        5 => $i % 3 ? 'Excellent organization and a warm welcome. Highly recommended!' : 'تجربة رائعة، التعامل ممتاز والمكان يستحق الزيارة.'][$stars]], $time);
            }
        }
        if ($cancel || ($done && $i >= 6 && $i < 16 && $i % 2)) {
            $refund = $cancel ? $price : round($price * .25, 3);
            $commission = round($refund * $rate / 100, 3);
            if ($cancel) {
                $time = $cancelledAt;
            }
            $penalty = $late ? round($refund * .15, 3) : 0;
            $refundId = $tx('refund', 'booking_funds', 'tourist', $refund - $penalty, 'succeeded', $time, ['parent_id' => $claim]);
            if ($penalty) {
                $tx('cancellation_penalty', 'booking_funds', 'provider', $penalty, 'succeeded', $time, ['parent_id' => $refundId]);
            }
            $tx('refund_adjustment', 'provider', 'tourist', $refund - $commission, 'recorded', $time, ['parent_id' => $claim]);
            $tx('refund_adjustment', 'platform', 'tourist', $commission, 'recorded', $time, ['parent_id' => $claim]);
            if ($cancel && $i % 2 === 0) {
                $amount = round($price * .15, 3);
                $debt = $tx('compensation', 'provider', 'tourist', $amount, 'outstanding', $time);
                $tx('platform_advance', 'platform', 'tourist', $amount, 'succeeded', $time, ['parent_id' => $debt]);
            }
        }
    }

    private function tripsAndPosts(): void
    {
        $places = DB::table('destinations')->where('is_active', 1)->where('is_deleted', 0)->orderBy('id')->get();
        $template = DB::table('trips')->where('user_id', $this->people[0])->firstOrFail();
        $services = DB::table('services')->whereIn('id', $this->ids['services'])->where('status', 'active')->get();
        foreach ($this->people as $j => $user) {
            foreach (['failed', 'cancelled'] as $status) {
                $key = "QA26-$status-$user";
                $order = $this->add('bookings', ['user_id' => $user, 'booking_number' => $key, 'record_type' => 'order',
                    'total_price' => 45, 'idempotency_key' => hash('sha256', $key), 'status' => $status]);
                $this->add('transactions', ['booking_id' => $order, 'reference' => $key.'-TX', 'transaction_type' => 'payment',
                    'source_party' => 'tourist', 'beneficiary_party' => 'booking_funds', 'amount' => 45, 'user_id' => $user,
                    'status' => $status, 'reason' => $status === 'failed' ? 'Test payment declined.' : 'Checkout cancelled.']);
            }
            for ($i = 0; $i < 30; $i++) {
                $place = $places[($i + $j) % count($places)];
                $day = $this->now->addDays($i + 2)->toDateString();
                $trip = $this->copy('trips', $template, ['user_id' => $user, 'guest_token' => null, 'title' => $place->name.' · '.['Weekend escape', 'Family day', 'Heritage walk'][$i % 3].' QA',
                    'status' => $i % 4 ? 'saved' : 'draft', 'start_date' => $day, 'end_date' => $day, 'starting_location' => $place->governorate,
                    'travelers_count' => 1 + $i % 6, 'budget' => 100 + $i * 20, 'planning_type' => $i % 2 ? 'manual' : 'ai', 'needs_guide' => 0, 'guide_with_vehicle' => 0]);
                $this->add('trip_interests', ['trip_id' => $trip, 'interest' => ['history', 'culture', 'nature', 'adventure'][$i % 4]]);
                $this->add('trip_items', ['trip_id' => $trip, 'destination_id' => $place->id, 'title' => $place->name, 'item_type' => 'destination',
                    'day_number' => 1, 'sort_order' => 1, 'estimated_cost' => $place->entry_fee ?? 0]);
                $this->add('favorites', ['user_id' => $user, 'service_id' => $services[($i * 3 + $j) % count($services)]->id, 'is_active' => 1, 'is_deleted' => 0]);
            }
        }
        for ($i = 0; $i < 144; $i++) {
            $place = $places[$i % count($places)];
            $user = $this->people[($i + intdiv($i, 8)) % 8];
            $at = $this->now->subMinutes(90 + $i * 80);
            $type = ['experience', 'question', 'discussion'][$i % 3];
            $title = ['A day in ', 'When should I visit ', 'Travel tips for ', 'Finding a quiet spot in ', 'Getting around '][$i % 5].$place->name.($type === 'question' ? '?' : '');
            $post = $this->add('posts', ['user_id' => $user, 'destination_id' => $place->id, 'post_type' => $type, 'title' => $title,
                'content' => ['The early morning light was beautiful. Bring water and allow extra time for the walk.',
                    'شو أفضل وقت للزيارة مع العائلة؟ وهل في مواقف قريبة؟', 'We took the scenic route and stopped for lunch. Which local places do you recommend?',
                    'The afternoon was quiet and the views were worth the trip.', 'Planning a weekend visit with friends. Is one day enough?'][$i % 5],
                'status' => $i < 120 ? 'published' : ($i % 2 ? 'pending' : 'hidden')], $at);
            if ($i >= 120) {
                continue;
            }
            for ($k = 0; $k < $i % 5; $k++) {
                $this->add('media', ['post_id' => $post, 'image_path' => $this->photos[($i + $k) % count($this->photos)], 'sort_order' => $k, 'is_primary' => $k === 0], $at);
            }
            for ($k = 0; $k < $i % 8; $k++) {
                $this->add('reactions', ['user_id' => $this->people[$k], 'post_id' => $post, 'reaction_type' => 'helpful', 'is_active' => 1, 'is_deleted' => 0], $at->addMinutes(2));
            }
            for ($k = 0; $k < ($i === 1 ? 48 : $i % 6); $k++) {
                $parent = $post;
                for ($depth = 0; $depth <= ($k % 4); $depth++) {
                    $parent = $this->add('posts', ['user_id' => $this->people[($k + $depth + 2) % 8], 'parent_id' => $parent, 'post_type' => 'discussion',
                        'content' => ['Thanks for the tips!', 'أنصحك تروح الصبح بكير.', 'Is there a guide available?', 'We booked a day ahead.', 'ممتاز، شكراً إلك!'][($depth + $k) % 5], 'status' => 'published'], $at->addMinutes(3 + $k + $depth));
                }
            }
            if ($i % 6 === 0) {
                $this->add('posts', ['user_id' => $this->people[0], 'shared_post_id' => $post, 'post_type' => 'discussion', 'content' => 'Saving this for our next trip.', 'status' => 'published', 'destination_id' => $place->id], $at->addMinutes(15));
            }
        }
    }

    private function applications(): void
    {
        $password = password_hash(Str::random(50), PASSWORD_BCRYPT);
        foreach (range(1, 32) as $i) {
            $user = $this->add('users', ['first_name' => 'Partner', 'last_name' => "QA $i", 'email' => "partner-$i@qa26.example.test",
                'role' => 'tourist', 'status' => 'active', 'password' => $password]);
            $this->add('provider_profiles', ['user_id' => $user, 'provider_type' => $i % 3 ? 'business' : 'guide', 'business_name' => "Jordan Trails QA $i",
                'governorate' => ['Amman', 'Aqaba', 'Madaba', 'Ajloun'][$i % 4], 'license_number' => "QA26-LIC-$i",
                'license_path' => 'provider-licenses/demo-application.pdf', 'license_expiry_date' => $this->now->addYear()->toDateString(),
                'verification_status' => $i % 2 ? 'pending' : 'rejected', 'rejection_reason' => $i % 2 ? null : 'The license does not match the registered business name.',
                'reviewed_at' => $i % 2 ? null : $this->now, 'reviewed_by' => $i % 2 ? null : $this->admin]);
        }
    }

    private function inbox(int $user, string $area): void
    {
        $provider = $area === 'provider';
        $admin = $area === 'admin';
        $types = [
            ['booking', 'Booking activity', 'Check the latest reservation details.', 'bookings'],
            ['payment', 'Payment activity', 'View your latest financial transactions.', $provider ? 'wallet' : ($admin ? 'payments' : 'transactions')],
            ['review', 'Customer reviews', 'See the latest traveler feedback.', 'reviews'],
            ['system', 'Account update', 'Review your current account information.', $provider ? 'profile' : ($admin ? 'applications' : 'settings')],
        ];
        for ($i = 0; $i < 64; $i++) {
            [$type,$title,$message,$tab] = $types[$i % 4];
            $url = $tab === 'reviews' && ! $provider ? '/community' : "/$area/$tab";
            $at = $this->now->subMinutes(1 + (int) ($i * $i * 3.5));
            $this->add('notifications',['user_id' => $user, 'type' => $type, 'title' => $title, 'message' => "$message · QA26-".($i + 1),
                'action_url' => $i === 55 ? null : $url, 'read_at' => $i % 3 === 0 ? $at->addSeconds(20) : null],$at);
        }
    }
}
