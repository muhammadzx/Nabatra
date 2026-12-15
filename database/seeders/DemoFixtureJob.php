<?php

namespace Database\Seeders;

use Illuminate\Contracts\Queue\ShouldQueue;

final class DemoFixtureJob implements ShouldQueue
{
    public function handle(): void
    {
        // Historical queue fixture. It has no external effects if retried.
    }
}
