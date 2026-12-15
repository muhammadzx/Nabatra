<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

final class DemoCoverageSeeder extends Seeder
{
    public function run(): void
    {
        app(DemoMonthSeeder::class)->extendExisting();
    }
}
