<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('posts')->restrictOnDelete();
            $table->foreignId('destination_id')->nullable()->constrained('destinations')->restrictOnDelete();
            $table->foreignId('provider_id')->nullable()->constrained('provider_profiles')->restrictOnDelete();
            $table->text('content');
            $table->enum('post_type', ['experience', 'question', 'discussion', 'promotional']);
            $table->enum('status', ['pending', 'published', 'hidden'])->default('published');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });

        Schema::create('reactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('post_id')->constrained('posts')->restrictOnDelete();
            $table->enum('reaction_type', ['helpful']);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_deleted')->default(false);
        });

        Schema::create('favorites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('destination_id')->nullable()->constrained('destinations')->restrictOnDelete();
            $table->foreignId('provider_id')->nullable()->constrained('provider_profiles')->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->dateTime('created_at')->useCurrent();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_deleted')->default(false);
        });

        Schema::create('media', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('destination_id')->nullable()->constrained('destinations')->restrictOnDelete();
            $table->foreignId('provider_id')->nullable()->constrained('provider_profiles')->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->foreignId('resource_id')->nullable()->constrained('service_resources')->restrictOnDelete();
            $table->foreignId('post_id')->nullable()->constrained('posts')->restrictOnDelete();
            $table->string('image_path');
            $table->boolean('is_primary')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->dateTime('created_at')->useCurrent();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_deleted')->default(false);
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->text('message');
            $table->string('type');
            $table->string('action_url')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->dateTime('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('media');
        Schema::dropIfExists('favorites');
        Schema::dropIfExists('reactions');
        Schema::dropIfExists('posts');
    }
};