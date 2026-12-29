<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_racks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_id')
                ->constrained('warehouses')
                ->cascadeOnDelete();
            $table->foreignId('storage_location_id')
                ->nullable()
                ->constrained('warehouse_storage_locations')
                ->nullOnDelete();
            $table->string('rack_code', 30);
            $table->string('rack_name', 120);
            $table->string('normalized_name', 120);
            $table->string('rack_type', 40)->default('rack');
            $table->string('aisle', 40)->nullable();
            $table->unsignedSmallInteger('shelf_count')->default(1);
            $table->unsignedSmallInteger('bin_count')->default(1);
            $table->text('description')->nullable();
            $table->integer('display_order')->default(0);
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->unique(['warehouse_id', 'rack_code'], 'uq_wh_rack_code');
            $table->unique(['warehouse_id', 'normalized_name'], 'uq_wh_rack_norm_name');
            $table->index(['warehouse_id', 'storage_location_id', 'status'], 'idx_wh_rack_loc_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_racks');
    }
};
