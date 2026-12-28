<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('item_categories') || ! Schema::hasTable('units')) {
            return;
        }

        $foreignKeys = Schema::getForeignKeys('item_categories');
        $hasDefaultUnitFk = collect($foreignKeys)->contains(function (array $fk): bool {
            return in_array('default_unit_id', $fk['columns'] ?? [], true)
                && ($fk['foreign_table'] ?? null) === 'units';
        });

        if ($hasDefaultUnitFk) {
            return;
        }

        $orphanCount = DB::table('item_categories')
            ->whereNotNull('default_unit_id')
            ->whereNotIn('default_unit_id', DB::table('units')->select('id'))
            ->count();

        if ($orphanCount > 0) {
            throw new RuntimeException(
                "Cannot add foreign key on item_categories.default_unit_id: {$orphanCount} orphan reference(s) exist."
            );
        }

        $indexes = Schema::getIndexes('item_categories');
        $hasIndex = collect($indexes)->contains(function (array $idx): bool {
            return ($idx['name'] ?? null) === 'idx_ic_default_unit_id';
        });

        Schema::table('item_categories', function (Blueprint $table) use ($hasIndex): void {
            if (! $hasIndex) {
                $table->index('default_unit_id', 'idx_ic_default_unit_id');
            }

            $table->foreign('default_unit_id', 'fk_ic_default_unit_id')
                ->references('id')
                ->on('units')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('item_categories')) {
            return;
        }

        $foreignKeys = Schema::getForeignKeys('item_categories');
        $hasFk = collect($foreignKeys)->contains(function (array $fk): bool {
            return in_array('default_unit_id', $fk['columns'] ?? [], true);
        });

        $indexes = Schema::getIndexes('item_categories');
        $hasIndex = collect($indexes)->contains(function (array $idx): bool {
            return ($idx['name'] ?? null) === 'idx_ic_default_unit_id';
        });

        Schema::table('item_categories', function (Blueprint $table) use ($hasFk, $hasIndex): void {
            if ($hasFk) {
                $table->dropForeign(['default_unit_id']);
            }
            if ($hasIndex) {
                $table->dropIndex('idx_ic_default_unit_id');
            }
        });
    }
};
