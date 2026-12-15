<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProviderProfile extends Model
{
    protected $table = 'provider_profiles';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'experience_years' => 'integer',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'license_expiry_date' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    public function availabilityRules(): HasMany
    {
        return $this->hasMany(Availability::class, 'provider_id')
            ->where(fn ($query) => $query->whereNull('service_id')->orWhereHas('service'));
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function destinationAssignments(): HasMany
    {
        return $this->hasMany(ProviderDestination::class, 'provider_id');
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class, 'provider_id');
    }

    public function languages(): HasMany
    {
        return $this->hasMany(ProviderLanguage::class, 'provider_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class, 'provider_id');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'provider_id');
    }

    public function resources(): HasMany
    {
        return $this->hasMany(ServiceResource::class, 'provider_id')
            ->where(fn ($query) => $query->whereNull('service_id')->orWhereHas('service'));
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class, 'provider_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'provider_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function destinations(): BelongsToMany
    {
        return $this->belongsToMany(Destination::class, 'provider_destinations', 'provider_id', 'destination_id')
            ->withPivot('id', 'is_active', 'is_deleted');
    }
}
