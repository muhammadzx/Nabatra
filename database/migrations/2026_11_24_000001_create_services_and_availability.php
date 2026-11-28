<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('provider_id')->constrained('provider_profiles')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('destination_id')->nullable()->constrained('destinations')->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->enum('service_type', ['hotel', 'camp', 'guesthouse', 'restaurant', 'guide', 'activity']);
            $table->decimal('price', 12, 3);
            $table->enum('pricing_type', ['person', 'group', 'night', 'day', 'hour', 'booking']);
            $table->enum('booking_type', ['resource', 'appointment', 'capacity', 'full_day']);
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->unsignedInteger('max_participants')->nullable();
            $table->text('requirements')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });

        Schema::create('service_resources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('provider_id')->constrained('provider_profiles')->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->string('name');
            $table->enum('resource_type', ['room', 'table', 'tent', 'vehicle']);
            $table->string('resource_number')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('capacity');
            $table->decimal('price', 12, 3);
            $table->enum('price_mode', ['replaces', 'adds']);
            $table->unsignedInteger('beds_count')->nullable();
            $table->string('vehicle_brand')->nullable();
            $table->string('vehicle_model')->nullable();
            $table->unsignedSmallInteger('vehicle_year')->nullable();
            $table->unsignedInteger('luggage_capacity')->nullable();
            $table->boolean('has_air_conditioning')->nullable()->default(false);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });

        Schema::create('availability', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('destination_id')->nullable()->constrained('destinations')->restrictOnDelete();
            $table->foreignId('provider_id')->nullable()->constrained('provider_profiles')->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->foreignId('resource_id')->nullable()->constrained('service_resources')->restrictOnDelete();
            $table->enum('availability_type', ['recurring', 'specific_date']);
            $table->unsignedTinyInteger('day_of_week')->nullable();
            $table->date('available_date')->nullable();
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedInteger('capacity')->nullable();
            $table->boolean('is_available')->default(true);
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->boolean('is_deleted')->default(false);
        });

        Schema::create('provider_languages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('provider_id')->constrained('provider_profiles')->restrictOnDelete();
            $table->string('language_code');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_deleted')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_languages');
        Schema::dropIfExists('availability');
        Schema::dropIfExists('service_resources');
        Schema::dropIfExists('services');
    }
};