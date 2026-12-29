<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_racks', function (Blueprint $table): void {
            $table->foreignId('master_storage_location_id')
                ->nullable()
                ->after('storage_location_id')
                ->constrained('storage_locations')
                ->nullOnDelete();

            $table->index(['warehouse_id', 'master_storage_location_id'], 'idx_wh_rack_master_loc');
        });
    }

    public function down(): void
    {
        Schema::table('warehouse_racks', function (Blueprint $table): void {
            $table->dropIndex('idx_wh_rack_master_loc');
            $table->dropConstrainedForeignId('master_storage_location_id');
        });
    }
};
