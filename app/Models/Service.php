<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Service extends Model
{
    use SoftDeletes;

    protected $table = 'services';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:3',
            'duration_minutes' => 'integer',
            'max_participants' => 'integer',
        ];
    }

    public function availabilityRules(): HasMany
    {
        return $this->hasMany(Availability::class, 'service_id');
    }

    public function publishedReviews(): HasManyThrough
    {
        return $this->hasManyThrough(Review::class, Booking::class, 'service_id', 'booking_id')
            ->where('reviews.status', 'published');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'service_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Destination::class, 'destination_id');
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class, 'service_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class, 'service_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class, 'provider_id');
    }

    public function resources(): HasMany
    {
        return $this->hasMany(ServiceResource::class, 'service_id');
    }

    public function tripItems(): HasMany
    {
        return $this->hasMany(TripItem::class, 'service_id');
    }
}
