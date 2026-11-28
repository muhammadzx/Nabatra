<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        $cutoff = now()->subMinutes(config('session.lifetime'))->timestamp;
        foreach (File::files(config('session.files')) as $file) {
            $id = $file->getFilename();
            if (! preg_match('/\A[a-zA-Z0-9]{40}\z/', $id) || $file->getMTime() < $cutoff) {
                continue;
            }

            DB::table(config('session.table'))->insertOrIgnore([
                'id' => $id,
                'payload' => base64_encode(File::sharedGet($file->getPathname())),
                'last_activity' => $file->getMTime(),
            ]);
        }
    }

    public function down(): void
    {
        // Imported sessions expire through Laravel's normal session garbage collection.
    }
};
