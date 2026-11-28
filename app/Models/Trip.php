<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Trip extends Model
{
    protected $table = 'trips';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'budget' => 'decimal:3',
            'travelers_count' => 'integer',
            'needs_guide' => 'boolean',
            'guide_with_vehicle' => 'boolean',
            'transportation_required' => 'boolean',
        ];
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'trip_id');
    }

    public function interests(): HasMany
    {
        return $this->hasMany(TripInterest::class, 'trip_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TripItem::class, 'trip_id');
    }

    public function belongsToTraveler(?User $user, ?string $guestToken): bool
    {
        return $this->user_id
            ? $user?->id === $this->user_id && $user->status === 'active'
            : $guestToken && $this->guest_token && hash_equals($this->guest_token, hash('sha256', $guestToken));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
