<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Destination;
use App\Models\Post;
use App\Models\Service;
use App\Models\Transaction;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PlatformRoutesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.key' => null]);

        if (getenv('JORDAN_TEST_MYSQL') !== '1') {
            config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
            $this->artisan('migrate')->assertSuccessful();
        }

        DB::beginTransaction();
        $this->seed(CatalogSeeder::class);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_catalog_and_public_pages_render_database_records(): void
    {
        $petra = Destination::where('name', 'Petra')->firstOrFail();
        $camp = Service::where('service_type', 'camp')->firstOrFail();
        $paths = [
            '/' => 'JORDAN', '/credits' => 'Image credits', '/destinations' => 'Petra',
            '/destinations/'.$petra->id => 'History and highlights', '/marketplace?type=Camp' => $camp->name,
            '/marketplace/'.$camp->id => 'Book this experience', '/planner' => 'Create a trip', '/community' => 'Travel Community',
            '/account/login' => 'Sign in', '/account/register' => 'Create your account', '/account/forgot' => 'Forgot password',
            '/provider/apply/business' => 'Tourism business',
        ];
        foreach ($paths as $url => $text) {
            $this->get($url)->assertOk()->assertSee($text);
        }
        $this->get('/admin')->assertRedirect(route('login'));
    }

    public function test_navbar_shows_auth_links_to_guests_and_role_specific_dashboards_to_users(): void
    {
        $this->get('/')->assertOk()->assertSee('Log in')->assertSee('Register')->assertDontSee('tourism-user-icon');

        $tourist = User::factory()->create();
        $this->actingAs($tourist)->get('/')->assertOk()->assertSee('Account options')
            ->assertDontSeeText('Dashboard');

        $provider = User::factory()->create();
        $provider->forceFill(['role' => 'provider'])->save();
        $this->actingAs($provider)->get('/')->assertOk()->assertSee('href="'.route('provider').'"', false)->assertSeeText('Dashboard')->assertDontSee('Admin dashboard');

        $this->actingAs($this->admin())->get('/')->assertOk()->assertSee('href="'.route('admin').'"', false)->assertSeeText('Dashboard')->assertDontSee('Provider dashboard');
    }

    public function test_guest_trip_is_stored_and_transferred_to_a_new_tourist(): void
    {
        config(['session.driver' => 'database']);
        $this->post('/planner', $this->tripData())->assertRedirect();
        $sessionId = session()->getId();
        $this->assertDatabaseHas('sessions', ['id' => $sessionId, 'user_id' => null]);
        $this->withCookie(config('session.cookie'), $sessionId);
        $trip = Trip::where('title', 'Test itinerary')->firstOrFail();
        $this->assertNotNull($trip->guest_token);
        $this->get('/planner/'.$trip->id)->assertOk()->assertSee($trip->title);
        $email = Str::uuid().'@example.test';
        $this->post('/account/register', ['first_name'=>'Sam','last_name'=>'Test','email'=>$email,
            'password'=>'A-safe-test-password-42','password_confirmation'=>'A-safe-test-password-42'])->assertRedirect(route('account'));
        $user = User::where('email', $email)->firstOrFail();
        $this->assertDatabaseHas('sessions', ['id' => session()->getId(), 'user_id' => $user->id]);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->assertAuthenticatedAs($user);
        $this->assertSame($user->id, $trip->refresh()->user_id);
        $this->assertNull($trip->guest_token);
        $this->assertNotSame('A-safe-test-password-42', $user->password);
        $this->get('/account/trips')->assertOk()->assertSee($trip->title);
        $this->get('/account')->assertOk()->assertSee('Upcoming trip')->assertSee('Saved destinations')
            ->assertSee('Recent activity')->assertSee('Upcoming bookings')->assertSee('You have no upcoming bookings.');
        $this->post('/account/logout')->assertRedirect('/');
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get('/planner/'.$trip->id)->assertNotFound();
        $this->post('/account/login', ['email'=>$email,'password'=>'A-safe-test-password-42'])->assertRedirect(route('account'));
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get('/planner/'.$trip->id)->assertOk();
    }

    public function test_trip_services_are_selected_from_cards_and_keep_their_destination_and_day(): void
    {
        $tourist = User::factory()->create();
        $jerash = Destination::where('name', 'Jerash')->firstOrFail();
        $petra = Destination::where('name', 'Petra')->firstOrFail();
        $walk = Service::where('destination_id', $jerash->id)->where('service_type', 'activity')->firstOrFail();
        $guide = Service::where('destination_id', $petra->id)->where('service_type', 'guide')->firstOrFail();
        $guide->update(['duration_minutes' => 120]);
        $this->actingAs($tourist)->post('/planner', $this->tripData())->assertRedirect();
        $trip = $tourist->trips()->firstOrFail();
        $add = route('planner.items', $trip);
        foreach ([[$jerash, '10:00'], [$petra, null]] as [$place, $time]) {
            $this->post($add, ['day_number' => 1, 'time' => $time, 'destination_id' => $place->id])
                ->assertSessionHasNoErrors()->assertRedirect(route('planner', $trip).'#trip-day-1');
        }
        $jerashStop = $trip->items()->where('destination_id', $jerash->id)->firstOrFail();
        $this->postJson($add, ['day_number' => 1, 'destination_id' => $petra->id])
            ->assertUnprocessable()->assertJsonValidationErrors('destination_id');
        $this->getJson(route('planner.service-options', [$trip, $guide, 'day_number' => 1]))->assertOk();
        $petraStop = $trip->items()->where('destination_id', $petra->id)->firstOrFail();
        $catalog = route('marketplace.trip', [$trip, $jerashStop]);
        $this->get(route('planner', $trip))->assertOk()->assertSee('View details')->assertSee('Places, services and bookings')
            ->assertSee('<h3>Ma’an</h3>', false)->assertSee('<h3>Jerash</h3>', false);
        $this->get($catalog)->assertOk()->assertSee($walk->name)->assertSee('Select service')->assertDontSee($guide->name);
        $this->from($catalog)->post($add, ['stop_id' => $jerashStop->id, 'service_id' => $guide->id, 'time' => '10:00'])
            ->assertRedirect($catalog)->assertSessionHasErrors('service_id');
        $this->post($add, ['stop_id' => $jerashStop->id, 'service_id' => $walk->id, 'time' => '10:00'])
            ->assertRedirect(route('planner', $trip).'#trip-day-1');
        $serviceItem = $trip->items()->where('service_id', $walk->id)->firstOrFail();
        $this->get(route('marketplace.trip', [$trip, $jerashStop, $serviceItem]))->assertOk()->assertSee('Select replacement');
        $this->post(route('planner.items', [$trip, $serviceItem]), ['stop_id' => $jerashStop->id, 'service_id' => $walk->id, 'time' => '11:00'])
            ->assertSessionHasNoErrors()->assertRedirect(route('planner', $trip).'#trip-day-1');
        $this->assertSame('11:00', $serviceItem->refresh()->start_at->format('H:i'));
        $params = [$trip, $walk, 'day_number' => 1, 'include_unavailable' => 1];
        $slots = $this->getJson(route('planner.service-options', $params))->assertOk()->json('options');
        $this->assertFalse(collect($slots)->firstWhere('time', '11:00')['available']);
        $editingSlots = $this->getJson(route('planner.service-options', $params + ['editingItem' => $serviceItem->id]))
            ->assertOk()->json('options');
        $this->assertTrue(collect($editingSlots)->firstWhere('time', '11:00')['available']);
        $this->postJson($add, ['stop_id' => $jerashStop->id, 'service_id' => $walk->id, 'time' => '11:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('time');
        $this->postJson($add, ['day_number' => 2, 'service_id' => $guide->id, 'time' => '08:00', 'add_destination' => true])->assertOk();
        $this->postJson($add, ['day_number' => 2, 'service_id' => $guide->id, 'time' => '08:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('service_id');
        $this->assertSame(2, $trip->items()->where('item_type', 'service')->count());
        $this->delete(route('planner.remove', [$trip, $jerashStop]))->assertSessionHasErrors('destination_id');
        $this->deleteJson(route('planner.remove-region', [$trip, $jerashStop]))->assertOk();
        $this->assertDatabaseMissing('trip_items', ['id' => $serviceItem->id]);
        $this->assertDatabaseHas('trip_items', ['id' => $petraStop->id]);
        $this->actingAs(User::factory()->create())->get($catalog)->assertNotFound();
    }

    public function test_slots_and_direct_changes_respect_travel_between_scheduled_destinations(): void
    {
        $tourist = User::factory()->create();
        $this->actingAs($tourist)->post('/planner', $this->tripData())->assertRedirect();
        $trip = $tourist->trips()->firstOrFail();
        $jerash = Destination::where('name', 'Jerash')->firstOrFail();
        $amman = Destination::where('name', 'Amman')->firstOrFail();
        $service = Service::where('destination_id', $amman->id)->firstOrFail();
        $service->update(['booking_type' => 'capacity', 'duration_minutes' => 60]);
        $date = $trip->start_date;
        $service->availabilityRules()->create([
            'availability_type' => 'specific_date', 'available_date' => $date->toDateString(),
            'start_time' => '08:00:00', 'end_time' => '20:00:00', 'capacity' => 4,
        ]);
        $trip->items()->create([
            'destination_id' => $jerash->id, 'day_number' => 1, 'title' => 'Jerash visit',
            'item_type' => 'destination', 'estimated_cost' => 20,
            'start_at' => $date->copy()->setTime(9, 1), 'end_at' => $date->copy()->setTime(12, 1),
        ]);
        $slots = collect($this->getJson(route('planner.service-options', [$trip, $service, 'day_number' => 1, 'include_unavailable' => 1]))
            ->assertOk()->json('options'));
        $data = ['day_number' => 1, 'service_id' => $service->id, 'add_destination' => true];
        foreach (['09:00', '12:30'] as $time) {
            $this->assertFalse($slots->firstWhere('time', $time)['available']);
            $this->postJson(route('planner.items', $trip), $data + ['time' => $time])
                ->assertUnprocessable()->assertJsonValidationErrors('time');
        }
        $this->assertTrue($slots->firstWhere('time', '14:00')['available']);
        $this->postJson(route('planner.items', $trip), $data + ['time' => '14:00'])->assertOk();
        $this->get(route('checkout.trip', $trip))->assertOk()->assertSee('Pay and confirm');
        $trip->items()->where('service_id', $service->id)->update([
            'start_at' => $date->copy()->setTime(12, 30), 'end_at' => $date->copy()->setTime(13, 30),
        ]);
        $this->get(route('checkout.trip', $trip))->assertOk()->assertSee('Day 1: Change '.$service->name.' at 12:30')
            ->assertSee('edit_item='.$trip->items()->where('service_id', $service->id)->value('id').'#trip-day-1', false)
            ->assertDontSee('Pay and confirm');
        $this->get(route('planner', $trip))->assertOk()->assertSee('data-picker-current-service="'.$service->id.'"', false);
        $this->postJson(route('checkout.store'), ['trip_id' => $trip->id, 'idempotency_key' => (string) Str::uuid(), 'scenario' => 'approved'])
            ->assertUnprocessable()->assertJsonValidationErrors('schedule');
        $this->assertDatabaseMissing('bookings', ['trip_id' => $trip->id]);
    }

    public function test_trip_picker_shows_available_resources_and_adds_the_selected_place_and_service(): void
    {
        $tourist = User::factory()->create();
        $camp = Service::where('service_type', 'camp')->firstOrFail();
        $this->actingAs($tourist)->post('/planner', $this->tripData())->assertRedirect();
        $trip = $tourist->trips()->firstOrFail();
        $this->get(route('planner', $trip))->assertOk()->assertSee('trip-picker.js')->assertSee('See available options');
        $optionsUrl = route('planner.service-options', [$trip, $camp, 'day_number' => 1, 'quantity' => 1]);
        $options = $this->getJson($optionsUrl)->assertOk()->json('options');
        $this->assertNotEmpty($options);
        $blockedResource = $options[0]['resource_id'];
        $camp->availabilityRules()->create([
            'provider_id' => $camp->provider_id, 'resource_id' => $blockedResource, 'availability_type' => 'specific_date',
            'available_date' => $trip->start_date->toDateString(), 'start_time' => '00:00', 'end_time' => '23:59',
            'is_available' => false,
        ]);
        $remaining = $this->getJson($optionsUrl)->assertOk()->json('options');
        $this->assertNotEmpty($remaining);
        $this->assertNotContains($blockedResource, array_column($remaining, 'resource_id'));
        $allSlots = $this->getJson($optionsUrl.'&include_unavailable=1')->assertOk()->json('options');
        $blockedSlots = collect($allSlots)->where('resource_id', $blockedResource);
        $this->assertNotEmpty($blockedSlots->all());
        $this->assertTrue($blockedSlots->every(fn ($slot) => ! $slot['available']));
        $selected = $remaining[0];
        $add = route('planner.items', $trip);
        $data = ['day_number' => 1, 'service_id' => $camp->id, 'time' => $selected['time'], 'resource_id' => $selected['resource_id'], 'quantity' => 1];
        $this->postJson($add, $data)->assertUnprocessable()->assertJsonValidationErrors('service_id');
        $this->assertSame(0, $trip->items()->count());
        $this->postJson($add, $data + ['add_destination' => true])->assertOk()
            ->assertJsonPath('redirect', route('planner', $trip).'#trip-day-1');
        $this->assertDatabaseHas('trip_items', ['trip_id' => $trip->id, 'item_type' => 'destination', 'destination_id' => $camp->destination_id, 'start_at' => null]);
        $this->assertDatabaseHas('trip_items', ['trip_id' => $trip->id, 'service_id' => $camp->id, 'resource_id' => $selected['resource_id'], 'estimated_cost' => $selected['total']]);
        $other = Destination::where('governorate', $camp->destination->governorate)->whereKeyNot($camp->destination_id)->firstOrFail();
        $this->postJson($add, $data + ['add_destination' => true])->assertUnprocessable()->assertJsonValidationErrors('service_id');
        $this->postJson($add, ['day_number' => 2, 'destination_id' => $other->id, 'governorate' => 'Outside the selected governorate'])
            ->assertUnprocessable()->assertJsonValidationErrors('destination_id');
        $this->postJson($add, ['day_number' => 1, 'destination_id' => $other->id, 'governorate' => $other->governorate])
            ->assertOk();
        $markup = $this->get(route('planner', $trip))->assertOk()->getContent();
        $this->assertSame(1, substr_count($markup, 'data-trip-region-open='));
        $this->postJson($add, ['day_number' => 1, 'title' => 'Parking', 'estimated_cost' => 2])->assertOk();
        $this->actingAs(User::factory()->create())->getJson($optionsUrl)->assertNotFound();
    }

    public function test_guided_trip_sends_planning_context_to_gemini_and_validates_its_suggestions(): void
    {
        config(['services.gemini.key' => 'gemini-test-key']);
        $place = Destination::where('name', 'Jerash')->firstOrFail();
        $activity = Service::where('destination_id', $place->id)->where('service_type', 'activity')->firstOrFail();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed',
            'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => json_encode([
                'days' => [
                    ['day' => 3, 'destination_id' => $place->id, 'service_ids' => [$activity->id, PHP_INT_MAX]],
                    ['day' => 2, 'destination_id' => PHP_INT_MAX, 'service_ids' => []],
                ],
            ])]]]],
        ])]);
        $tourist = User::factory()->create();
        $this->actingAs($tourist)->post('/planner', array_replace($this->tripData(), [
            'planning_type' => 'ai', 'interests' => ['history'], 'food_preferences' => 'Vegetarian',
        ]))->assertSessionHas('message', 'Gemini suggested this itinerary. Service options were checked against the catalog.');
        Http::assertSent(fn ($request) => $request->hasHeader('x-goog-api-key', 'gemini-test-key') && $request['store'] === false
            && str_contains($request['input'], 'Vegetarian') && str_contains($request['input'], 'history')
            && ! str_contains($request['input'], $tourist->email));
        $trip = $tourist->trips()->firstOrFail();
        $this->assertTrue($trip->items()->where('day_number', 3)->where('service_id', $activity->id)->exists(),
            $trip->items()->get(['day_number', 'title', 'start_at'])->toJson());
        $this->assertTrue($trip->items()->where('day_number', 2)->where('item_type', 'destination')->exists());
    }

    public function test_guided_trip_reserves_driving_time_from_amman_before_aqaba_bookings(): void
    {
        $aqaba = Destination::where('name', 'Aqaba')->firstOrFail();
        $aqaba->update(['recommended_duration' => 60]);
        $service = Service::where('destination_id', $aqaba->id)->where('service_type', 'activity')->firstOrFail();
        $service->update(['duration_minutes' => 60]);
        $date = now()->addDays(4)->toDateString();
        foreach (['10:00', '14:00'] as $time) {
            $service->availabilityRules()->create([
                'availability_type' => 'specific_date', 'available_date' => $date,
                'start_time' => $time.':00', 'end_time' => $time === '10:00' ? '11:00:00' : '15:00:00',
                'capacity' => 4,
            ]);
        }
        $tourist = User::factory()->create();
        $this->actingAs($tourist)->post('/planner', array_replace($this->tripData(), [
            'start_date' => $date, 'end_date' => $date, 'planning_type' => 'ai',
            'starting_location' => 'عمّان', 'destination' => $aqaba->id,
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $items = $tourist->trips()->firstOrFail()->items;
        $visit = $items->firstWhere('item_type', 'destination');
        $this->assertSame($aqaba->id, $visit->destination_id);
        $this->assertSame('12:30', $visit->start_at->format('H:i'));
        $this->assertStringContainsString('Allow 270 minutes', $visit->notes);
        $this->assertSame('14:00', $items->firstWhere('service_id', $service->id)?->start_at->format('H:i'));
    }

    public function test_guided_trip_uses_traveler_preferences_and_available_daily_services(): void
    {
        $guide = Service::where('service_type', 'guide')->firstOrFail();
        $place = $guide->destination;
        $data = array_replace($this->tripData(), [
            'planning_type' => 'ai', 'starting_location' => $place->name, 'needs_guide' => true, 'guide_with_vehicle' => true,
            'preferred_language' => 'English', 'accommodation_type' => 'guesthouse', 'food_preferences' => 'Vegetarian',
            'end_date' => now()->addDays(5)->toDateString(),
        ]);
        $date = now()->addDays(4);
        foreach (['activity' => ['16:00', '18:00'], 'restaurant' => ['18:30', '21:00']] as $kind => [$from, $to]) {
            $service = Service::create([
                'category_id' => $guide->category_id, 'provider_id' => $guide->provider_id, 'destination_id' => $place->id,
                'name' => $kind === 'restaurant' ? 'Vegetarian dinner' : 'Petra evening walk',
                'service_type' => $kind, 'pricing_type' => 'booking', 'booking_type' => 'capacity',
                'price' => 15, 'duration_minutes' => 60, 'max_participants' => 4, 'status' => 'active',
            ]);
            foreach ([$date, $date->copy()->addDay()] as $available) {
                $service->availabilityRules()->create([
                    'availability_type' => 'specific_date', 'available_date' => $available->toDateString(),
                    'start_time' => $from, 'end_time' => $to, 'capacity' => 4,
                ]);
            }
        }

        $tourist = User::factory()->create();
        $this->actingAs($tourist)->post('/planner', $data)->assertSessionHasNoErrors()->assertRedirect();
        $trip = $tourist->trips()->firstOrFail();
        foreach ([1, 2] as $day) {
            $items = $trip->items()->where('day_number', $day)->with('service', 'resource')->get();
            $this->assertSame($place->id, $items->firstWhere('item_type', 'destination')->destination_id);
            $types = $items->pluck('service.service_type')->filter()->values()->all();
            foreach (['guide', 'activity', 'restaurant'] as $type) {
                $this->assertContains($type, $types);
            }
            $this->assertSame('vehicle', $items->firstWhere('service_id', $guide->id)->resource->resource_type);
            $this->assertSame($day === 1, in_array('guesthouse', $types, true));
            $this->assertFalse($items->contains('title', 'Meal estimate'));
        }
        $this->get(route('planner', $trip))->assertOk()->assertSee('Vegetarian dinner')->assertSee('Places, services and bookings');
        $this->get(route('destinations', $place))->assertOk()->assertSee('Reviews of experiences at this destination');
    }

    public function test_single_checkout_decline_retry_idempotency_and_provider_cancellation(): void
    {
        $tourist = User::factory()->create();
        $service = Service::where('service_type','camp')->firstOrFail();
        $resource = $service->resources()->firstOrFail();
        $data = $this->selection($service) + ['resource_id'=>$resource->id,'idempotency_key'=>(string)Str::uuid()];
        $this->actingAs($tourist)->get('/checkout/service?'.http_build_query($data))->assertOk()->assertSee('Booking summary');
        $this->post('/checkout', $data+['scenario'=>'declined'])->assertSessionHasErrors('booking');
        $this->assertSame(0, $tourist->bookings()->count());
        $this->post('/checkout', $data+['scenario'=>'approved'])->assertSessionHasNoErrors()->assertRedirect();
        $order = $tourist->bookings()->where('record_type','order')->firstOrFail();
        $booking = $order->children()->firstOrFail();
        $this->post('/checkout', $data+['scenario'=>'approved'])->assertRedirect(route('checkout',$order));
        $this->assertSame(2, $tourist->bookings()->count());
        $this->get('/checkout/'.$order->id.'?view=invoice')->assertOk()->assertSee($order->invoice_number);
        $this->get('/checkout/'.$order->id)->assertOk()->assertSee($order->invoice_number)->assertSee('Print invoice');
        $this->get('/checkout/'.$booking->id)->assertOk()->assertSee('Reschedule');
        $this->actingAs(User::factory()->create())->postJson('/checkout', array_replace($data,['scenario'=>'approved','idempotency_key'=>(string)Str::uuid()]))->assertUnprocessable();
        $this->get('/checkout/'.$order->id)->assertNotFound();
        $this->actingAs($service->provider->user)->post('/checkout/'.$booking->id.'/cancel',['reason'=>'Provider unavailable'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $booking->refresh()->status);
        $this->assertSame($booking->total_price, $booking->transactions()->where('transaction_type','refund')->firstOrFail()->amount);
        $this->assertEquals(round((float)$booking->total_price*.15,3), $booking->transactions()->where('transaction_type','platform_advance')->firstOrFail()->amount);
    }

    public function test_full_trip_checkout_rolls_back_when_one_service_becomes_unavailable(): void
    {
        $tourist = User::factory()->create();
        $trip = $tourist->trips()->create($this->tripData());
        $service = Service::where('service_type','activity')->where('booking_type','capacity')->firstOrFail();
        $start = now()->addDays(4)->setTime(11,30);
        foreach ([1,2] as $day) {
            $trip->items()->create(['day_number'=>$day,'title'=>$service->name,'service_id'=>$service->id,'item_type'=>'service',
                'estimated_cost'=>$service->price,'start_at'=>$start->copy()->addDays($day-1),'end_at'=>$start->copy()->addDays($day-1)->addHours(2)]);
        }
        $service->availabilityRules()->create(['provider_id'=>$service->provider_id,'availability_type'=>'specific_date',
            'available_date'=>$start->copy()->addDay()->toDateString(),'start_time'=>'09:00','end_time'=>'17:30','is_available'=>false]);
        $this->actingAs($tourist)->get('/checkout/trip/'.$trip->id)->assertOk()->assertSee('Edit the preserved itinerary');
        $this->get('/planner/'.$trip->id)->assertOk()->assertSee('Remove item')->assertSee('class="trip-stop__remove"', false)
            ->assertSee('service needs attention before booking');
        $data = ['trip_id'=>$trip->id,'idempotency_key'=>(string)Str::uuid(),'scenario'=>'approved'];
        $this->postJson('/checkout',$data)->assertUnprocessable();
        $this->assertSame(0,$tourist->bookings()->count());
        $this->assertSame('draft',$trip->refresh()->status);
        $service->availabilityRules()->where('availability_type','specific_date')->update(['is_active'=>false]);
        $this->post('/checkout',$data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(3,$tourist->bookings()->count());
        $this->assertSame('booked',$trip->refresh()->status);
    }

    public function test_objection_freezes_earnings_and_admin_approval_splits_the_refund(): void
    {
        $tourist = User::factory()->create();
        $admin = $this->admin();
        $service = Service::where('service_type','guide')->firstOrFail();
        $booking = $tourist->bookings()->create(['record_type'=>'booking','booking_number'=>(string)Str::uuid(),'service_id'=>$service->id,
            'service_name'=>$service->name,'total_price'=>100,'commission_rate'=>10,'status'=>'completed','settlement_status'=>'pending',
            'end_at'=>now()->subDays(2),'settlement_due_at'=>now()->addDays(28),'objection_deadline'=>now()->addDays(28)]);
        $this->actingAs($tourist)->post('/checkout/'.$booking->id.'/review',['rating'=>5,'comment'=>'Excellent guide'])->assertSessionHasNoErrors();
        $this->get('/checkout/'.$booking->id)->assertOk()->assertSee('View review')
            ->assertSee('Excellent guide')->assertDontSee('Write a review');
        $this->post('/checkout/'.$booking->id.'/objection',['reason'=>'Part of the service was missed'])->assertSessionHasNoErrors();
        $this->assertSame('frozen',$booking->refresh()->settlement_status);
        $objection = $booking->transactions()->where('transaction_type','objection')->firstOrFail();
        $this->post('/admin/manage/objections/'.$objection->id,['status'=>'approved','refund_rate'=>40,'admin_response'=>'Accepted'])->assertForbidden();
        $this->actingAs($admin)->get('/admin/objections')->assertOk()->assertSee('Review objection');
        $this->post('/admin/manage/objections/'.$objection->id,['status'=>'approved','refund_rate'=>40,'admin_response'=>'Accepted'])->assertSessionHasNoErrors();
        $this->assertSame('pending',$booking->refresh()->settlement_status);
        $this->assertEquals(40,$objection->refresh()->children()->where('transaction_type','refund')->firstOrFail()->amount);
        $this->assertEquals(36,$objection->children()->where('source_party','provider')->firstOrFail()->amount);
        $this->assertEquals(4,$objection->children()->where('source_party','platform')->firstOrFail()->amount);
    }

    public function test_provider_application_and_community_write_to_database_with_role_checks(): void
    {
        $tourist = User::factory()->create();
        $admin = $this->admin();
        $image = file_get_contents(public_path('jordan/assets/siq.webp'));
        $this->actingAs($tourist)->post('/community', [
            'post_type' => 'question', 'content' => 'Which trail is best?',
            'images' => [UploadedFile::fake()->createWithContent('trail.webp', $image)],
        ])->assertSessionHasNoErrors();
        $post = Post::where('user_id',$tourist->id)->firstOrFail();
        $imagePath = $post->media()->firstOrFail()->image_path;
        $this->assertSame($image, $this->get('/'.$imagePath)->assertOk()->assertHeader('Content-Type', 'image/webp')->getContent());
        $this->post('/community/'.$post->id,['parent_id'=>$post->id,'content'=>'An early walk.'])->assertSessionHasNoErrors();
        $this->post('/community/'.$post->id.'/reaction')->assertRedirect();
        $this->get('/community/'.$post->id)->assertOk()->assertSee('An early walk.');
        $comment = $post->replies()->firstOrFail();
        $reply = $this->postJson('/community/'.$comment->id, ['content' => 'Thanks for the tip.'])->assertCreated();
        $this->assertStringContainsString('Thanks for the tip.', $reply->json('html'));
        $nested = $comment->replies()->firstOrFail();
        $replyToReply = $this->postJson('/community/'.$nested->id, ['content' => '@Maya Khalil: You are welcome.'])->assertCreated();
        $this->assertStringContainsString('You are welcome.', $replyToReply->json('html'));
        $this->get('/community')->assertOk()->assertSee('Thanks for the tip.')->assertSee('You are welcome.')
            ->assertSee('A helpful community')->assertSee('Share advice from your own experience.')
            ->assertSee('Show 2 replies')->assertDontSee('Hide replies');
        $this->get(route('community.profile', $tourist))->assertOk()->assertSee($post->content)
            ->assertDontSee($tourist->email);
        $repost = $this->postJson(route('community.share', $post), ['content' => 'Worth sharing.'])->assertCreated();
        $this->assertStringContainsString('Worth sharing.', $repost->json('html'));
        $this->assertStringContainsString('Reposted', $repost->json('html'));
        $shared = $tourist->posts()->where('shared_post_id', $post->id)->firstOrFail();
        $this->get(route('community', $shared))->assertOk()->assertSee('Worth sharing.')->assertSee($post->content);
        $license = "%PDF-1.4 demo document\n".str_repeat('x', 1100000);
        $this->post('/provider/apply',[
            'provider_type'=>'business','business_name'=>'Test Camp','governorate'=>'Aqaba','description'=>'A camp',
            'license_number'=>'LIC-TEST','license_expiry_date'=>now()->addYear()->toDateString(),
            'license'=>UploadedFile::fake()->createWithContent('license.pdf', $license),
        ])->assertSessionHasNoErrors()->assertRedirect(route('provider.apply','pending'));
        $profile = $tourist->providerProfile()->firstOrFail();
        $this->assertDatabaseHas('uploaded_files', ['path' => $profile->license_path]);
        $this->get('/storage/'.$profile->license_path)->assertForbidden();
        $download = $this->get(route('provider.license', $profile))->assertOk()->assertDownload(basename($profile->license_path));
        $this->assertSame(hash('sha256', $license), hash('sha256', $download->getContent()));
        $this->get('/provider')->assertForbidden();
        $this->actingAs($admin)->get('/admin/providers?list=pending&q=LIC-TEST&type=other')
            ->assertOk()->assertSeeText('Test Camp')->assertSeeText('Approve provider')->assertSee(route('provider.license.preview',$profile));
        $this->get(route('provider.license.preview',$profile))->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->get(route('provider.license',$profile))->assertDownload();
        $this->post('/admin/manage/applications/'.$profile->id,['verification_status'=>'rejected'])->assertSessionHasErrors('rejection_reason');
        $this->actingAs($admin)->post('/admin/manage/applications/'.$profile->id,['verification_status'=>'approved'])->assertSessionHasNoErrors();
        $this->assertSame('provider',$tourist->refresh()->role);
        $profile->refresh()->update(['license_expiry_date'=>today()->addDays(15)]);
        $this->get('/admin/providers?list=expiring&q=LIC-TEST')->assertOk()->assertSeeText('Test Camp')->assertDontSeeText('Approve provider');
        $this->get('/admin/providers?list=pending&q=LIC-TEST')->assertOk()->assertSeeText('No providers match');
        $profile->update(['verification_status'=>'pending']);
        $this->post('/admin/manage/applications/'.$profile->id,['verification_status'=>'rejected','rejection_reason'=>'Incomplete license'])->assertSessionHasNoErrors();
        $this->get('/admin/providers?q=LIC-TEST')->assertSeeText('Incomplete license');
        $profile->update(['verification_status'=>'approved','rejection_reason'=>null]);
        $this->actingAs($tourist)->postJson('/community', [
            'post_type'=>'promotional','title'=>'Camp offer','content'=>'A promotion published immediately.',
        ])->assertCreated()->assertJsonPath('message','Post published.');
        $promotion = $tourist->posts()->where('title','Camp offer')->firstOrFail();
        $this->assertSame('published', $promotion->status);
        $this->actingAs($admin)->postJson('/api/admin/manage/posts/'.$promotion->id, ['status'=>'hidden'])->assertOk();
        $this->assertSame('hidden',$promotion->refresh()->status);
        $this->actingAs($tourist)->get('/provider/services')->assertOk()->assertSee('Add service');
        $category = \App\Models\Category::where('type','service')->where('name','Activity')->firstOrFail();
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->post('/provider/manage/services', [
            'destination_id'=>Destination::firstOrFail()->id,'image'=>UploadedFile::fake()->image('tour.jpg'),
            'category_id'=>$category->id,'name'=>'New tour','description'=>'A tour','service_type'=>'activity','price'=>25,
            'pricing_type'=>'person','booking_type'=>'capacity','max_participants'=>8,'duration_minutes'=>120,'status'=>'active',
        ])->assertSessionHasNoErrors();
        $listing = $profile->services()->where('name','New tour')->firstOrFail();
        $this->post('/provider/manage/availability', ['service_id'=>$listing->id,'availability_type'=>'recurring','day_of_week'=>1,
            'start_time'=>'09:00','end_time'=>'17:00','is_available'=>1,'is_active'=>1])->assertSessionHasNoErrors();
        $this->assertSame(1,$listing->availabilityRules()->count());
        foreach (['overview','profile','resources','availability','calendar','bookings','reviews','wallet','notifications'] as $tab) {
            $this->get('/provider/'.$tab)->assertOk();
        }
        $this->actingAs($admin);
        foreach (['overview','users','applications','providers','categories','destinations','services','orders','bookings','invoices','payments','refunds',
            'compensation','earnings','settlements','penalties','posts','comments','reviews','notifications'] as $tab) {
            if ($tab === 'orders') {
                $this->get('/admin/orders')->assertRedirectContains(route('admin',['tab'=>'bookings','listing'=>'orders']));
                $this->get('/admin/bookings?listing=orders')->assertOk()->assertSeeText('Booking orders');
                continue;
            }
            $this->get('/admin/'.$tab)->assertOk();
        }
    }

    public function test_ajax_community_composer_requires_title_and_returns_rendered_post(): void
    {
        $tourist = User::factory()->create();
        $this->actingAs($tourist)->postJson('/community', [
            'content' => 'A clear description of a day in Petra.',
            'post_type' => 'experience',
        ])->assertUnprocessable()->assertJsonValidationErrors('title');

        $response = $this->postJson('/community', [
            'title' => 'A day in Petra',
            'content' => 'A clear description of a day in Petra.',
            'post_type' => 'experience',
        ])->assertCreated()->assertJsonPath('message', 'Post published.');

        $this->assertStringContainsString('A day in Petra', $response->json('html'));
        $this->assertDatabaseHas('posts', [
            'user_id' => $tourist->id,
            'title' => 'A day in Petra',
            'content' => 'A clear description of a day in Petra.',
        ]);
        $this->get('/community')->assertOk()->assertSee('A day in Petra');
    }

    public function test_rescheduling_preserves_the_original_on_failure_and_updates_price_on_success(): void
    {
        $tourist = User::factory()->create();
        $service = Service::where('service_type','camp')->firstOrFail();
        $small = $service->resources()->orderBy('price')->firstOrFail();
        $large = $service->resources()->orderByDesc('price')->firstOrFail();
        $data = $this->selection($service) + ['resource_id'=>$small->id,'idempotency_key'=>(string)Str::uuid(),'scenario'=>'approved'];
        $this->actingAs($tourist)->post('/checkout',$data)->assertSessionHasNoErrors();
        $booking = $tourist->bookings()->where('record_type','booking')->firstOrFail();
        $new = ['start_at'=>now()->addDays(5)->format('Y-m-d').'T15:00','resource_id'=>$large->id,'quantity'=>1];
        $this->postJson('/checkout/'.$booking->id.'/reschedule',$new+['scenario'=>'declined'])->assertUnprocessable();
        $this->assertSame($small->id,$booking->refresh()->resource_id);
        $this->post('/checkout/'.$booking->id.'/reschedule',$new+['scenario'=>'approved'])->assertSessionHasNoErrors();
        $this->assertSame($large->id,$booking->refresh()->resource_id);
        $this->assertEquals((float)$large->price,$booking->parent->total_price);
        $payment = $booking->transactions()->where('transaction_type','payment')->firstOrFail();
        $this->assertEquals((float)$large->price-(float)$small->price,$payment->amount);
        $this->assertStringContainsString('Rescheduled from',$payment->reason);
    }

    public function test_cancellation_boundary_and_future_earnings_recover_compensation(): void
    {
        $tourist = User::factory()->create();
        $service = Service::where('service_type','guide')->firstOrFail();
        $ledger = app(\App\Services\BookingLedger::class);
        $bookings = app(\App\Services\BookingService::class);
        $this->freezeTime();
        $create = fn ($start,$end,$status='confirmed') => $tourist->bookings()->create([
            'record_type'=>'booking','booking_number'=>(string)Str::uuid(),'service_id'=>$service->id,'service_name'=>$service->name,
            'total_price'=>100,'commission_rate'=>10,'status'=>$status,'settlement_status'=>'pending',
            'start_at'=>$start,'end_at'=>$end,'settlement_due_at'=>$end->copy()->addDays(30),'objection_deadline'=>$end->copy()->addDays(30),
        ]);
        $atBoundary = $create(now()->addHours(48),now()->addHours(56));
        $this->actingAs($tourist)->post('/checkout/'.$atBoundary->id.'/cancel',['reason'=>'Plans changed'])->assertSessionHasNoErrors();
        $this->assertEquals(100,$atBoundary->transactions()->where('transaction_type','refund')->firstOrFail()->amount);
        $late = $create(now()->addHours(47),now()->addHours(55));
        $this->post('/checkout/'.$late->id.'/cancel',['reason'=>'Plans changed'])->assertSessionHasNoErrors();
        $this->assertEquals(85,$late->transactions()->where('transaction_type','refund')->firstOrFail()->amount);
        $providerCancel = $create(now()->addDays(4),now()->addDays(4)->addHours(8));
        $this->actingAs($service->provider->user)->post('/checkout/'.$providerCancel->id.'/cancel',['reason'=>'Operator unavailable'])->assertSessionHasNoErrors();
        $liability = $providerCancel->transactions()->where('transaction_type','compensation')->firstOrFail();
        $this->assertSame('outstanding',$liability->status);
        $earning = $create(now()->subDays(32),now()->subDays(31),'completed');
        $ledger->distribute($earning,100);
        $bookings->completeAndSettle();
        $this->assertSame('settled',$earning->refresh()->settlement_status);
        $this->assertSame('recorded',$liability->refresh()->status);
        $this->assertEquals(15,$liability->children()->where('transaction_type','penalty_recovery')->firstOrFail()->amount);
    }
    public function test_admin_tourist_list_filters_pages_exports_and_changes_status(): void
    {
        $admin = $this->admin();
        $admin->forceFill(['first_name'=>'TouristFixture'])->save();
        $users = User::factory()->count(12)->create(['first_name'=>'TouristFixture','role'=>'tourist','status'=>'active']);
        $url = '/admin/users?q=TouristFixture&status=active';
        $this->actingAs($admin)->get($url.'&page=2')->assertOk()
            ->assertViewHas('records', fn ($rows) => $rows->total() === 12 && $rows->count() === 2);
        $csv = $this->get($url.'&export=csv')->assertOk()->streamedContent();
        $this->assertStringNotContainsString($admin->email, $csv);
        foreach ($users as $user) {
            $this->assertStringContainsString($user->email, $csv);
        }
        $this->from($url)->post('/admin/manage/users/'.$user->id, ['status'=>'suspended'])->assertRedirect($url);
        $this->get('/admin/users?status=suspended&q='.urlencode($user->email))->assertOk()->assertSeeText($user->email);
    }

    public function test_admin_period_includes_the_last_minute_and_survives_navigation(): void
    {
        $this->actingAs($this->admin());
        foreach (['09:59:59','10:00:00','10:15:59','10:16:00'] as $time) {
            User::factory()->create(['role'=>'tourist','created_at'=>'2025-01-02 '.$time]);
        }
        $range = '?from=2025-01-02T10:00&to=2025-01-02T10:15';
        $this->get('/admin'.$range)->assertOk()->assertSee('data-periods')->assertSee('from=2025-01-02T10%3A00', false)
            ->assertViewHas('counts', fn ($counts) => $counts['Users'] === 2);
        $this->get('/admin/users')->assertOk()->assertViewHas('records', fn ($rows) => $rows->total() === 2)
            ->assertViewHas('growth', fn ($growth) => array_sum($growth) === 2);
        $this->get('/admin/bookings?from=2025-03-03T11:00&to=2025-03-04T16:30')->assertOk();
        $this->get('/admin')->assertSee('value="2025-03-04T16:30"', false);
        $this->get('/admin/services?reset_period=1')->assertRedirect();
        $this->get('/admin/users')->assertSee(today()->format('Y-m-d').'T23:59');
        $this->getJson('/api/admin/users'.$range)->assertOk();
        $this->getJson('/admin/users?from=2025-01-03T10:00&to=2025-01-02T10:15')->assertUnprocessable();
    }

    public function test_admin_can_archive_a_destination_without_removing_its_record(): void
    {
        $destination = Destination::where('name', 'Petra')->firstOrFail();
        $destination->update(['created_at'=>now()]);
        $this->actingAs($this->admin())->get('/admin/destinations?q=Petra')->assertOk()
            ->assertSee('aria-label="Delete Petra"', false);
        $this->postJson('/api/admin/manage/archivedestination/'.$destination->id)->assertOk();
        $this->assertDatabaseHas('destinations', ['id'=>$destination->id,'is_deleted'=>true]);
        $this->get('/admin/destinations?q=Petra')->assertOk()->assertDontSee('aria-label="Delete Petra"', false);
    }

    public function test_guest_contact_messages_reach_the_admin_inbox(): void
    {
        $this->get('/contact')->assertOk()->assertSeeText('Send us a message');
        $this->from('/contact')->post('/contact',['email'=>'invalid'])->assertSessionHasErrors(['name','email','subject','message']);
        $this->post('/contact',['name'=>'Guest QA','email'=>'guest@example.test','subject'=>'Travel question','message'=>'Can you help?'])
            ->assertRedirect(route('contact'))->assertSessionHas('contact_sent',true);
        $this->assertDatabaseHas('contact_messages',['subject'=>'Travel question','user_id'=>null]);
        $this->get('/admin/contact')->assertRedirect(route('login'));
        $this->actingAs($this->admin())->get('/admin/contact')->assertOk()->assertSeeText('Travel question')->assertSeeText('Can you help?');
        $this->get('/contact')->assertSee($this->app['auth']->user()->email);
        $id = DB::table('contact_messages')->where('subject','Travel question')->value('id');
        $this->from('/admin/contact')->post('/admin/contact/'.$id,['action'=>'read'])->assertRedirect('/admin/contact');
        $this->get('/admin/contact?unread=1')->assertOk()->assertDontSeeText('Travel question');
        $this->from('/admin/contact')->post('/admin/contact/'.$id,['action'=>'delete'])->assertRedirect('/admin/contact');
        $this->assertSoftDeleted('contact_messages',['id'=>$id]);
        $this->get('/admin/contact')->assertOk()->assertDontSeeText('Travel question');
    }

    public function test_workspace_middleware_rejects_other_roles_and_inactive_accounts(): void
    {
        foreach (['/account','/provider','/admin','/admin/contact'] as $path) {
            $this->get($path)->assertRedirect(route('login'));
        }
        foreach (['tourist','provider','admin'] as $role) {
            $user = User::factory()->create(['role'=>$role,'status'=>'active']);
            $this->actingAs($user)->get('/account/settings')->assertOk();
            if ($role !== 'admin') {
                $this->get('/admin/contact')->assertForbidden();
                $this->post('/admin/contact/1',['action'=>'delete'])->assertForbidden();
                $this->getJson('/api/admin/overview')->assertForbidden();
            }
            if ($role !== 'provider') {
                $this->get('/provider')->assertForbidden();
                $this->post('/provider/manage/service/1')->assertForbidden();
            }
        }
        $this->actingAs(User::factory()->create(['role'=>'admin','status'=>'suspended']))
            ->getJson('/api/admin/overview')->assertForbidden();
        $this->get('/admin')->assertRedirect(route('login'));
    }

    private function tripData(): array
    {
        return ['title'=>'Test itinerary','start_date'=>now()->addDays(4)->toDateString(),'end_date'=>now()->addDays(6)->toDateString(),
            'travelers_count'=>2,'planning_type'=>'manual'];
    }

    private function selection(Service $service): array
    {
        return ['service_id'=>$service->id,'start_at'=>now()->addDays(4)->format('Y-m-d').'T15:00','participants_count'=>2,'quantity'=>1];
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role'=>'admin'])->save();

        return $user;
    }
}
