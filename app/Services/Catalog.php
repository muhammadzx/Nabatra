<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Destination;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;

class Catalog
{
    public static function destinations(): Builder
    {
        return Destination::query()->where('is_active', true)->where('is_deleted', false)
            ->whereHas('category', fn (Builder $query) => $query->where('is_active', true)->where('is_deleted', false))
            ->with(['category', 'media' => self::publicMedia(...)]);
    }

    public static function services(): Builder
    {
        return Service::query()->where('status', 'active')
            ->whereHas('category', fn (Builder $query) => $query->where('is_active', true)->where('is_deleted', false))
            ->whereHas('provider', fn (Builder $query) => $query->where('verification_status', 'approved')
                ->whereHas('user', fn (Builder $user) => $user->where('status', 'active')))
            ->with(['category', 'provider', 'destination.media' => self::publicMedia(...), 'media' => self::publicMedia(...)]);
    }

    public static function categories(string $type): Builder
    {
        return Category::query()->where('type', $type)->where('is_active', true)->where('is_deleted', false)->orderBy('name');
    }

    public static function publicMedia($query): void
    {
        $query->where('is_active', true)->where('is_deleted', false)->orderByDesc('is_primary')->orderBy('sort_order');
    }
}
