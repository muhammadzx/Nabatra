<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->renameColumn('name', 'first_name');
            $table->string('last_name')->default('');
            $table->string('phone')->nullable();
            $table->string('nationality')->nullable();
            $table->enum('gender', ['female', 'male', 'other', 'prefer_not_to_say'])->nullable();
            $table->enum('role', ['tourist', 'provider', 'admin'])->default('tourist');
            $table->enum('status', ['active', 'suspended', 'inactive'])->default('active');
            $table->string('profile_image')->nullable();
            $table->dateTime('email_verified_at')->nullable()->change();
            $table->dateTime('created_at')->nullable()->change();
            $table->dateTime('updated_at')->nullable()->change();
        });

        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->enum('type', ['destination', 'provider', 'service']);
            $table->string('image')->nullable();
            $table->decimal('commission_rate', 6, 3)->nullable();
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->boolean('is_deleted')->default(false);
        });

        Schema::create('provider_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->enum('provider_type', ['business', 'guide']);
            $table->string('business_name')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('experience_years')->nullable();
            $table->string('governorate');
            $table->string('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('website_url')->nullable();
            $table->string('menu_url')->nullable();
            $table->string('license_number');
            $table->string('license_path');
            $table->date('license_expiry_date');
            $table->enum('verification_status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('rejection_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });

        Schema::create('destinations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->longText('history')->nullable();
            $table->text('famous_for')->nullable();
            $table->string('governorate');
            $table->string('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('entry_fee', 12, 3)->nullable();
            $table->unsignedInteger('recommended_duration')->nullable();
            $table->string('official_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->boolean('is_deleted')->default(false);
        });

        Schema::create('provider_destinations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('provider_id')->constrained('provider_profiles')->restrictOnDelete();
            $table->foreignId('destination_id')->constrained('destinations')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_deleted')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_destinations');
        Schema::dropIfExists('destinations');
        Schema::dropIfExists('provider_profiles');
        Schema::dropIfExists('categories');
        Schema::table('users', function (Blueprint $table): void {
            $table->renameColumn('first_name', 'name');
            $table->dropColumn(['last_name', 'phone', 'nationality', 'gender', 'role', 'status', 'profile_image']);
            $table->timestamp('email_verified_at')->nullable()->change();
            $table->timestamp('created_at')->nullable()->change();
            $table->timestamp('updated_at')->nullable()->change();
        });
    }
};
