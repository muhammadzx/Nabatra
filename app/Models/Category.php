<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $table = 'categories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'commission_rate' => 'decimal:3',
            'is_active' => 'boolean',
            'is_deleted' => 'boolean',
        ];
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function destinations(): HasMany
    {
        return $this->hasMany(Destination::class, 'category_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function providerProfiles(): HasMany
    {
        return $this->hasMany(ProviderProfile::class, 'category_id');
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class, 'category_id');
    }
}
