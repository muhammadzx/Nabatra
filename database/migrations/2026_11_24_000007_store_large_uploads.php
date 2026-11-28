<?php

use App\Services\DatabaseUploads;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('uploaded_file_chunks')) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement('CREATE TABLE uploaded_file_chunks (
                    path VARCHAR(255) NOT NULL, position SMALLINT UNSIGNED NOT NULL, contents MEDIUMBLOB NOT NULL,
                    PRIMARY KEY (path, position),
                    FOREIGN KEY (path) REFERENCES uploaded_files(path) ON DELETE CASCADE
                )');
            } else {
                Schema::create('uploaded_file_chunks', function (Blueprint $table): void {
                    $table->string('path');
                    $table->unsignedSmallInteger('position');
                    $table->binary('contents');
                    $table->primary(['path', 'position']);
                    $table->foreign('path')->references('path')->on('uploaded_files')->cascadeOnDelete();
                });
            }
        }

        if (app()->runningUnitTests()) {
            return;
        }

        foreach (['public' => ['destinations', 'community'], 'local' => ['provider-licenses', 'objection-evidence']] as $disk => $directories) {
            $storage = Storage::disk($disk);
            foreach ($directories as $directory) {
                foreach ($storage->allFiles($directory) as $path) {
                    if (! DB::table('uploaded_files')->where('path', $path)->exists()) {
                        DatabaseUploads::write($path, $storage->mimeType($path), $storage->get($path));
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('uploaded_file_chunks');
    }
};
