<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class ResetDemoDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $connection = DB::connection();
        if (! app()->environment('local') || ! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
            || ! in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost'], true)
            || $connection->getDatabaseName() !== 'jordan_tourism_v84') {
            throw new RuntimeException('The reset is restricted to the local jordan_tourism_v84 database.');
        }

        $tables = Schema::getTableListing($connection->getDatabaseName(), schemaQualified: false);
        DB::transaction(function () use ($tables): void {
            Schema::withoutForeignKeyConstraints(function () use ($tables): void {
                foreach (array_diff($tables, ['migrations']) as $table) {
                    DB::table($table)->delete();
                }
            });
            $this->call(DemoMonthSeeder::class);
        });
    }
}
