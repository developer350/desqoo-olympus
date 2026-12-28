<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->dropSoftDeletesFrom('units', [
            'idx_units_base_deleted',
            'idx_units_deleted_order_name',
            'idx_units_cat_deleted_status',
            'uq_units_active_normalized_name',
            'uq_units_active_normalized_symbol',
            'uq_units_active_base_per_category',
        ], [
            'active_normalized_name',
            'active_normalized_symbol',
            'active_base_category_id',
        ], [
            'normalized_name' => 'uq_units_normalized_name',
            'normalized_symbol' => 'uq_units_normalized_symbol',
        ], 'idx_units_base_unit_id', ['base_unit_id']);

        $this->dropSoftDeletesFrom('unit_categories', [
            'uq_uc_active_normalized_name',
            'idx_uc_deleted_status_order',
            'idx_uc_deleted_norm_name',
        ], [
            'active_normalized_name',
        ], [
            'normalized_name' => 'uq_uc_normalized_name',
        ]);
    }

    public function down(): void
    {
        foreach (['units', 'unit_categories'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->softDeletes();
                });
            }
        }
    }

    /**
     * @param  list<string>  $oldIndexes
     * @param  list<string>  $oldColumns
     * @param  array<string, string>  $uniqueColumns
     * @param  list<string>  $extraIndexColumns
     */
    private function dropSoftDeletesFrom(
        string $table,
        array $oldIndexes,
        array $oldColumns,
        array $uniqueColumns,
        ?string $extraIndexName = null,
        array $extraIndexColumns = [],
    ): void {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'deleted_at')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        $indexes = collect(Schema::getIndexes($table))->keyBy('name');

        if ($extraIndexName !== null && ! $indexes->has($extraIndexName)) {
            Schema::table($table, function (Blueprint $blueprint) use ($extraIndexName, $extraIndexColumns): void {
                $blueprint->index($extraIndexColumns, $extraIndexName);
            });
        }

        foreach ($oldIndexes as $index) {
            if (! $indexes->has($index)) {
                continue;
            }

            if (in_array($driver, ['sqlite', 'pgsql'], true)) {
                DB::statement("DROP INDEX IF EXISTS \"{$index}\"");
            } else {
                DB::statement("DROP INDEX `{$index}` ON `{$table}`");
            }
        }

        $existingColumns = Schema::getColumnListing($table);
        $columnsToDrop = array_values(array_filter($oldColumns, fn (string $col): bool => in_array($col, $existingColumns, true)));
        $columnsToDrop[] = 'deleted_at';

        Schema::table($table, function (Blueprint $blueprint) use ($columnsToDrop): void {
            $blueprint->dropColumn($columnsToDrop);
        });

        $indexes = collect(Schema::getIndexes($table));
        foreach ($uniqueColumns as $column => $indexName) {
            $hasUnique = $indexes->contains(fn (array $idx): bool => ($idx['unique'] ?? false)
                && ($idx['columns'] ?? []) === [$column]);
            if (! $hasUnique) {
                Schema::table($table, function (Blueprint $blueprint) use ($column, $indexName): void {
                    $blueprint->unique($column, $indexName);
                });
            }
        }
    }
};
