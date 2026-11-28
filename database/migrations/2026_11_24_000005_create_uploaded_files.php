<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('CREATE TABLE uploaded_files (path VARCHAR(255) PRIMARY KEY, mime_type VARCHAR(255) NOT NULL, contents LONGBLOB NOT NULL)');
        } else {
            Schema::create('uploaded_files', function (Blueprint $table): void {
                $table->string('path')->primary();
                $table->string('mime_type');
                $table->binary('contents');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('uploaded_files');
    }
};
