<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Remove the retired Unit-to-Category association from existing installs. */
    public function up(): void
    {
        if (! Schema::hasTable('units')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        $indexes = collect(Schema::getIndexes('units'))->keyBy('name');

        if ($indexes->has('uq_units_active_base_per_category')) {
            if (in_array($driver, ['sqlite', 'pgsql'], true)) {
                DB::statement('DROP INDEX IF EXISTS uq_units_active_base_per_category');
            } else {
                DB::statement('DROP INDEX uq_units_active_base_per_category ON units');
            }
        }

        if (in_array($driver, ['mysql', 'mariadb'], true) && Schema::hasColumn('units', 'active_base_category_id')) {
            DB::statement('ALTER TABLE units DROP COLUMN active_base_category_id');
        }

        $hasCategoryFk = collect(Schema::getForeignKeys('units'))->contains(
            fn (array $fk): bool => in_array('unit_category_id', $fk['columns'] ?? [], true)
        );

        if ($hasCategoryFk) {
            Schema::table('units', function (Blueprint $table): void {
                $table->dropForeign(['unit_category_id']);
            });
        }

        if ($indexes->has('idx_units_cat_deleted_status')) {
            Schema::table('units', function (Blueprint $table): void {
                $table->dropIndex('idx_units_cat_deleted_status');
            });
        }

        if (Schema::hasColumn('units', 'unit_category_id')) {
            Schema::table('units', function (Blueprint $table): void {
                $table->dropColumn('unit_category_id');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('units') || Schema::hasColumn('units', 'unit_category_id')) {
            return;
        }

        Schema::table('units', function (Blueprint $table): void {
            $table->foreignId('unit_category_id')->nullable()->constrained('unit_categories')->restrictOnDelete();
            $table->index(['unit_category_id', 'deleted_at', 'status'], 'idx_units_cat_deleted_status');
        });
    }
};
