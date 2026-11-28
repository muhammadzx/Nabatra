<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('bookings')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained('trips')->restrictOnDelete();
            $table->foreignId('trip_item_id')->nullable()->constrained('trip_items')->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->foreignId('resource_id')->nullable()->constrained('service_resources')->restrictOnDelete();
            $table->foreignId('replacement_for_id')->nullable()->unique()->constrained('bookings')->restrictOnDelete();
            $table->enum('record_type', ['order', 'booking']);
            $table->string('booking_number')->unique();
            $table->string('invoice_number')->nullable()->unique();
            $table->string('idempotency_key')->nullable()->unique();
            $table->string('service_name')->nullable();
            $table->string('resource_name')->nullable();
            $table->dateTime('start_at')->nullable();
            $table->dateTime('end_at')->nullable();
            $table->unsignedInteger('participants_count')->nullable();
            $table->unsignedInteger('quantity')->nullable();
            $table->decimal('unit_price', 12, 3)->nullable();
            $table->decimal('resource_price', 12, 3)->nullable();
            $table->decimal('total_price', 12, 3);
            $table->decimal('commission_rate', 6, 3)->nullable();
            $table->enum('status', ['pending', 'paid', 'confirmed', 'completed', 'cancelled', 'failed']);
            $table->enum('settlement_status', ['pending', 'frozen', 'settled', 'cancelled'])->nullable();
            $table->dateTime('settlement_due_at')->nullable();
            $table->dateTime('objection_deadline')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });

        Schema::create('transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('provider_id')->nullable()->constrained('provider_profiles')->restrictOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('transactions')->restrictOnDelete();
            $table->string('reference')->unique();
            $table->enum('transaction_type', ['payment', 'refund', 'provider_earning', 'platform_commission', 'cancellation_penalty', 'compensation', 'objection', 'refund_adjustment', 'platform_advance', 'penalty_recovery']);
            $table->enum('source_party', ['booking_funds', 'tourist', 'provider', 'platform']);
            $table->enum('beneficiary_party', ['booking_funds', 'tourist', 'provider', 'platform']);
            $table->decimal('amount', 12, 3)->nullable();
            $table->decimal('refund_rate', 6, 3)->nullable();
            $table->enum('status', ['pending', 'succeeded', 'failed', 'recorded', 'outstanding', 'submitted', 'approved', 'rejected', 'cancelled'])->default('pending');
            $table->text('reason')->nullable();
            $table->string('evidence_path')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('admin_response')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->dateTime('processed_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });

        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('bookings')->restrictOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->enum('status', ['published', 'hidden', 'pending'])->default('published');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('bookings');
    }
};