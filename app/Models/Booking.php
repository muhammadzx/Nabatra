<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    protected $table = 'bookings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'participants_count' => 'integer',
            'quantity' => 'integer',
            'unit_price' => 'decimal:3',
            'resource_price' => 'decimal:3',
            'total_price' => 'decimal:3',
            'commission_rate' => 'decimal:3',
            'settlement_due_at' => 'datetime',
            'objection_deadline' => 'datetime',
            'confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Booking::class, 'parent_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'parent_id');
    }

    public function replacement(): HasOne
    {
        return $this->hasOne(Booking::class, 'replacement_for_id');
    }

    public function replacementFor(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'replacement_for_id');
    }

    public function resource(): BelongsTo
    {
        return $this->belongsTo(ServiceResource::class, 'resource_id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class, 'booking_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_id')->withTrashed();
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'booking_id');
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'trip_id');
    }

    public function tripItem(): BelongsTo
    {
        return $this->belongsTo(TripItem::class, 'trip_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
