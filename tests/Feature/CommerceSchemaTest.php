<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Category;
use App\Models\Destination;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CommerceSchemaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('JORDAN_TEST_MYSQL') !== '1') {
            config([
                'database.default' => 'sqlite',
                'database.connections.sqlite.database' => ':memory:',
            ]);
            $this->artisan('migrate')->assertSuccessful();
        }

        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_revised_tables_and_foreign_keys_are_installed(): void
    {
        $expected = [
            'users' => 0, 'provider_profiles' => 3, 'categories' => 1, 'destinations' => 2,
            'provider_destinations' => 2, 'services' => 3, 'service_resources' => 2,
            'availability' => 4, 'media' => 5, 'trips' => 1, 'trip_items' => 4, 'bookings' => 8,
            'transactions' => 5, 'provider_languages' => 1, 'trip_interests' => 1, 'reviews' => 1,
            'posts' => 5, 'reactions' => 2, 'favorites' => 4, 'notifications' => 1,
        ];

        foreach ($expected as $table => $keys) {
            $this->assertTrue(Schema::hasTable($table), $table);
            $this->assertCount($keys, Schema::getForeignKeys($table), $table);
        }

        foreach (['booking_orders', 'payments', 'financial_transactions', 'financial_objections', 'booking_changes'] as $legacy) {
            $this->assertFalse(Schema::hasTable($legacy), $legacy);
        }
    }

    public function test_models_navigate_orders_replacements_and_transaction_hierarchy(): void
    {
        $tourist = User::factory()->create();
        $host = User::factory()->create();
        $provider = $host->providerProfile()->create([
            'provider_type' => 'business',
            'governorate' => 'Amman',
            'license_number' => 'SCHEMA-TEST',
            'license_path' => 'tests/license.pdf',
            'license_expiry_date' => '2030-11-24',
        ]);
        $destination = $tourist->createdDestinations()->create([
            'category_id' => Category::create(['name' => 'History', 'type' => 'destination'])->id,
            'name' => 'Test destination',
            'governorate' => 'Amman',
        ]);
        $destination->providerAssignments()->create(['provider_id' => $provider->id]);
        $service = Service::create([
            'provider_id' => $provider->id,
            'category_id' => Category::create(['name' => 'Activity', 'type' => 'service'])->id,
            'destination_id' => $destination->id,
            'name' => 'Test service',
            'service_type' => 'activity',
            'price' => 20,
            'pricing_type' => 'person',
            'booking_type' => 'capacity',
        ]);
        $order = $tourist->bookings()->create([
            'record_type' => 'order', 'booking_number' => 'SCHEMA-ORDER', 'total_price' => 20, 'status' => 'paid',
        ]);
        $booking = $order->children()->create([
            'user_id' => $tourist->id, 'service_id' => $service->id, 'record_type' => 'booking',
            'booking_number' => 'SCHEMA-BOOKING', 'total_price' => 20, 'status' => 'confirmed',
        ]);
        $replacement = $order->children()->create([
            'user_id' => $tourist->id, 'service_id' => $service->id, 'record_type' => 'booking',
            'booking_number' => 'SCHEMA-REPLACEMENT', 'replacement_for_id' => $booking->id,
            'total_price' => 20, 'status' => 'confirmed',
        ]);
        $payment = $order->transactions()->create([
            'reference' => 'SCHEMA-PAYMENT', 'transaction_type' => 'payment', 'source_party' => 'tourist',
            'beneficiary_party' => 'booking_funds', 'amount' => 20,
        ]);
        $refund = $payment->children()->create([
            'booking_id' => $booking->id, 'reference' => 'SCHEMA-REFUND', 'transaction_type' => 'refund',
            'source_party' => 'booking_funds', 'beneficiary_party' => 'tourist', 'amount' => 5,
        ]);

        $this->assertInstanceOf(ProviderProfile::class, $provider->user->providerProfile);
        $this->assertInstanceOf(Destination::class, $provider->destinations()->first());
        $this->assertTrue($booking->parent->is($order));
        $this->assertTrue($booking->replacement->is($replacement));
        $this->assertTrue($replacement->replacementFor->is($booking));
        $this->assertTrue($refund->parent->is($payment));
        $this->assertInstanceOf(Transaction::class, $booking->transactions()->first());

        $this->expectException(QueryException::class);
        Booking::create([
            'user_id' => $tourist->id, 'record_type' => 'booking', 'service_id' => $service->id,
            'booking_number' => 'SCHEMA-DUPLICATE', 'replacement_for_id' => $booking->id,
            'total_price' => 20, 'status' => 'confirmed',
        ]);
    }
}
