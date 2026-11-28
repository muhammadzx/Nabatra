<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('guest_token')->nullable()->unique();
            $table->string('title');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('starting_location')->nullable();
            $table->decimal('budget', 12, 3)->nullable();
            $table->unsignedInteger('travelers_count');
            $table->enum('trip_type', ['road_trip', 'family_trip', 'weekend_escape', 'solo_adventure', 'cultural_tour'])->nullable();
            $table->boolean('needs_guide')->default(false);
            $table->boolean('guide_with_vehicle')->default(false);
            $table->string('preferred_language')->nullable();
            $table->enum('accommodation_type', ['any', 'hotel', 'camp', 'guesthouse'])->nullable();
            $table->text('food_preferences')->nullable();
            $table->boolean('transportation_required')->default(false);
            $table->enum('planning_type', ['manual', 'ai']);
            $table->enum('status', ['draft', 'saved', 'booked'])->default('draft');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });

        Schema::create('trip_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trip_id')->constrained('trips')->restrictOnDelete();
            $table->foreignId('destination_id')->nullable()->constrained('destinations')->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->foreignId('resource_id')->nullable()->constrained('service_resources')->restrictOnDelete();
            $table->unsignedInteger('day_number');
            $table->string('title');
            $table->enum('item_type', ['destination', 'service', 'expense']);
            $table->dateTime('start_at')->nullable();
            $table->dateTime('end_at')->nullable();
            $table->decimal('estimated_cost', 12, 3);
            $table->unsignedInteger('sort_order')->default(0);
            $table->text('notes')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });

        Schema::create('trip_interests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trip_id')->constrained('trips')->restrictOnDelete();
            $table->enum('interest', ['history', 'nature', 'adventure', 'culture']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_interests');
        Schema::dropIfExists('trip_items');
        Schema::dropIfExists('trips');
    }
};