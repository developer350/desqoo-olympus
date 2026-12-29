<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_racks', function (Blueprint $table): void {
            $table->string('zone_code', 40)->nullable()->after('description');
            $table->string('row', 40)->nullable()->after('aisle');
            $table->string('rack_number', 40)->nullable()->after('row');
            $table->boolean('capacity_tracking')->default(false)->after('bin_count');
            $table->decimal('maximum_capacity', 14, 3)->nullable()->after('capacity_tracking');
            $table->foreignId('capacity_unit_id')
                ->nullable()
                ->after('maximum_capacity')
                ->constrained('units')
                ->nullOnDelete();
            $table->decimal('max_weight_per_shelf', 14, 3)->nullable()->after('capacity_unit_id');
            $table->text('remarks')->nullable()->after('display_order');

            $table->unique('rack_code', 'uq_warehouse_racks_code');
            $table->unique(['master_storage_location_id', 'rack_number'], 'uq_wr_loc_rack_number');
            $table->index(['warehouse_id', 'master_storage_location_id', 'status'], 'idx_wr_wh_loc_status');
            $table->index(['rack_type', 'status'], 'idx_wr_type_status');
            $table->index('zone_code', 'idx_wr_zone');
        });
    }

    public function down(): void
    {
        Schema::table('warehouse_racks', function (Blueprint $table): void {
            $table->dropIndex('idx_wr_zone');
            $table->dropIndex('idx_wr_type_status');
            $table->dropIndex('idx_wr_wh_loc_status');
            $table->dropUnique('uq_wr_loc_rack_number');
            $table->dropUnique('uq_warehouse_racks_code');
            $table->dropConstrainedForeignId('capacity_unit_id');
            $table->dropColumn([
                'zone_code',
                'row',
                'rack_number',
                'capacity_tracking',
                'maximum_capacity',
                'max_weight_per_shelf',
                'remarks',
            ]);
        });
    }
};
