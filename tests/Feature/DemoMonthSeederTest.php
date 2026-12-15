<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Trip;
use App\Services\AvailabilityCalendar;
use App\Services\Catalog;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoCoverageSeeder;
use Database\Seeders\DemoMonthSeeder;
use Database\Seeders\RegionalServiceSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DemoMonthSeederTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        $this->artisan('migrate')->assertSuccessful();
    }

    public function test_the_demo_fills_the_schema_and_shifts_the_itinerary_window_with_the_clock(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-02-10 11:00:00', 'Asia/Amman'));
        $this->seed(DemoMonthSeeder::class);

        $this->assertSame(
            array_map(fn ($day) => now()->startOfDay()->addDays($day)->toDateString(), range(0, 29)),
            DB::table('trips')->distinct()->orderBy('start_date')->pluck('start_date')->all(),
        );
        foreach (array_diff(Schema::getTableListing(schemaQualified: false), ['migrations']) as $table) {
            $this->assertGreaterThanOrEqual(10, DB::table($table)->count(), $table.' has fewer than ten fixtures');
        }
        $coverage = DB::table('bookings')->join('services', 'services.id', '=', 'bookings.service_id')
            ->where('bookings.booking_number', 'like', 'DEMO-COVERAGE-%-BOOKING')->where('bookings.status', 'confirmed')
            ->join('trip_items', 'trip_items.id', '=', 'bookings.trip_item_id')
            ->whereColumn('trip_items.destination_id', 'services.destination_id')
            ->groupBy('services.destination_id')->selectRaw('services.destination_id, COUNT(*) AS total')->pluck('total');
        $this->assertSame(array_fill(0, 10, 10), $coverage->map(fn ($count) => (int) $count)->all());
        $before = DB::table('bookings')->count();
        $this->seed(DemoCoverageSeeder::class);
        $this->assertSame($before, DB::table('bookings')->count());
        $calendar = app(AvailabilityCalendar::class);
        $day = CarbonImmutable::now()->addDay()->startOfDay();
        $this->assertGreaterThanOrEqual(30, Catalog::destinations()->count());
        $this->assertSame(12, Catalog::destinations()->get()->pluck('governorate')->unique()->count());
        foreach (Catalog::destinations()->pluck('id') as $destination) {
            $inventory = Catalog::services()->where('destination_id', $destination)->get();
            foreach (['guide', 'restaurant', 'activity', 'hotel', 'camp', 'guesthouse'] as $kind) {
                $this->assertGreaterThanOrEqual(10, $inventory->where('service_type', $kind)->count());
            }
            $this->assertGreaterThanOrEqual(10, $inventory->where('service_type', 'guide')->pluck('provider_id')->unique()->count());
            foreach (['guide', 'restaurant'] as $kind) {
                $service = Catalog::services()->where('destination_id', $destination)->where('service_type', $kind)->firstOrFail();
                $this->assertTrue($calendar->hasAvailability($service, $day, $day->addDays(6), 2, false), $service->name);
            }
        }
        $services = Catalog::services()->count();
        $this->seed(RegionalServiceSeeder::class);
        $this->assertSame($services, Catalog::services()->count());
        $tourist = User::whereEmail(DemoMonthSeeder::ACCOUNTS['tourist'][0])->firstOrFail();
        config(['services.gemini.key' => null]);
        $this->actingAs($tourist)->post('/planner', [
            'title' => 'Daily schedule verification', 'start_date' => $day->toDateString(), 'end_date' => $day->addDays(3)->toDateString(),
            'travelers_count' => 2, 'planning_type' => 'ai', 'planning_pace' => 'full', 'budget' => 900,
            'starting_location' => 'Amman Citadel', 'needs_guide' => true, 'interests' => ['history'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $itinerary = Trip::where('title', 'Daily schedule verification')->firstOrFail();
        $this->assertSame('full', $itinerary->planning_pace);
        $this->assertSame(4, $itinerary->items()->where('item_type', 'destination')->distinct()->count('destination_id'));
        foreach ($itinerary->items()->whereNotNull('service_id')->with('service')->orderBy('start_at')->get()->groupBy('day_number') as $items) {
            $this->assertContains('guide', $items->pluck('service.service_type'));
            $this->assertContains('restaurant', $items->pluck('service.service_type'));
            $this->assertContains('activity', $items->pluck('service.service_type'));
            $this->assertLessThanOrEqual(1, $items->where('service.pricing_type', 'night')->count());
            $previousEnd = null;
            foreach ($items as $item) {
                if ($previousEnd) {
                    $this->assertTrue($item->start_at->gte($previousEnd->copy()->addMinutes(15)));
                }
                $previousEnd = $item->service->pricing_type === 'night' ? $item->start_at->copy()->addMinutes(30) : $item->end_at;
            }
        }
        foreach (DemoMonthSeeder::ACCOUNTS as $role => [$email, $password]) {
            $account = User::whereEmail($email)->firstOrFail();
            $this->assertSame($role, $account->role);
            $this->assertTrue(Hash::check($password, $account->password));
        }
        $this->assertEqualsCanonicalizing(['pending', 'paid', 'confirmed', 'completed', 'cancelled', 'failed'],
            DB::table('bookings')->distinct()->pluck('status')->all());
        $this->assertEqualsCanonicalizing(['pending', 'frozen', 'settled', 'cancelled'],
            DB::table('bookings')->whereNotNull('settlement_status')->distinct()->pluck('settlement_status')->all());
        $this->assertEqualsCanonicalizing([
            'payment', 'refund', 'provider_earning', 'platform_commission', 'cancellation_penalty', 'compensation',
            'objection', 'refund_adjustment', 'platform_advance', 'penalty_recovery',
        ], DB::table('transactions')->distinct()->pluck('transaction_type')->all());
        $this->assertEqualsCanonicalizing([
            'pending', 'succeeded', 'failed', 'recorded', 'outstanding', 'submitted', 'approved', 'rejected', 'cancelled',
        ], DB::table('transactions')->distinct()->pluck('status')->all());
        $paths = DB::table('media')->pluck('image_path');
        $this->assertCount($paths->count(), $paths->unique());
        foreach ($paths as $path) {
            if (str_starts_with($path, 'storage/')) {
                $this->assertDatabaseHas('uploaded_files', ['path' => substr($path, 8)]);
            } else {
                $this->assertNotFalse(getimagesize(public_path($path)), $path);
            }
        }
    }
}
