<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceResource extends Model
{
    protected $table = 'service_resources';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'price' => 'decimal:3',
            'beds_count' => 'integer',
            'vehicle_year' => 'integer',
            'luggage_capacity' => 'integer',
            'has_air_conditioning' => 'boolean',
        ];
    }

    public function availabilityRules(): HasMany
    {
        return $this->hasMany(Availability::class, 'resource_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'resource_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class, 'resource_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class, 'provider_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_id');
    }

    public function tripItems(): HasMany
    {
        return $this->hasMany(TripItem::class, 'resource_id');
    }
}
