<?php

namespace Database\Factories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DemoTableFactory
{
    private array $columns = [];

    public function __construct(private readonly CarbonImmutable $day) {}

    public function create(string $table, array $state, ?CarbonImmutable $at = null): ?int
    {
        $columns = $this->columns[$table] ??= array_column(Schema::getColumns($table), null, 'name');
        $values = $state;
        foreach (['created_at', 'updated_at'] as $timestamp) {
            if (isset($columns[$timestamp]) && ! array_key_exists($timestamp, $values)) {
                $values[$timestamp] = $at ?? $this->day;
            }
        }
        foreach ($columns as $name => $column) {
            if ($column['nullable'] && $column['default'] === null && ! array_key_exists($name, $values)) {
                $values[$name] = null;
            }
        }

        $query = DB::table($table);
        if (isset($columns['id']) && $columns['id']['auto_increment']) {
            return $query->insertGetId($values);
        }

        $query->insert($values);

        return null;
    }
}
