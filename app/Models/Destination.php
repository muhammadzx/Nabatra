<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Destination extends Model
{
    protected $table = 'destinations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'entry_fee' => 'decimal:3',
            'recommended_duration' => 'integer',
            'is_active' => 'boolean',
            'is_deleted' => 'boolean',
        ];
    }

    public function availabilityRules(): HasMany
    {
        return $this->hasMany(Availability::class, 'destination_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class, 'destination_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class, 'destination_id');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'destination_id');
    }

    public function providerAssignments(): HasMany
    {
        return $this->hasMany(ProviderDestination::class, 'destination_id');
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class, 'destination_id');
    }

    public function tripItems(): HasMany
    {
        return $this->hasMany(TripItem::class, 'destination_id');
    }

    public function providers(): BelongsToMany
    {
        return $this->belongsToMany(ProviderProfile::class, 'provider_destinations', 'destination_id', 'provider_id')
            ->withPivot('id', 'is_active', 'is_deleted');
    }
}
