<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['History', 'Nature', 'Adventure', 'Culture'] as $name) {
            Category::firstOrCreate(['name' => $name, 'type' => 'destination']);
        }

        foreach (['Accommodation' => 12, 'Restaurant' => 10, 'Guide' => 10, 'Activity' => 14] as $name => $rate) {
            Category::firstOrCreate(
                ['name' => $name, 'type' => 'service'],
                ['commission_rate' => $rate],
            );
        }
    }
}
