<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_id')
                ->constrained('warehouses')
                ->restrictOnDelete();
            $table->foreignId('parent_location_id')
                ->nullable()
                ->constrained('storage_locations')
                ->restrictOnDelete();
            $table->unsignedBigInteger('parent_scope_id')->default(0);
            $table->string('location_code', 30);
            $table->string('location_name', 150);
            $table->string('normalized_name', 150);
            $table->string('location_type', 50);
            $table->text('description')->nullable();

            // Location Identification
            $table->string('zone_code', 40)->nullable();
            $table->string('aisle', 40)->nullable();
            $table->string('row', 40)->nullable();
            $table->string('area_name', 120)->nullable();
            $table->string('location_barcode', 100)->nullable();
            $table->text('qr_code')->nullable();

            // Storage Configuration
            $table->boolean('allow_stock_receipt')->default(true);
            $table->boolean('allow_stock_issue')->default(true);
            $table->boolean('allow_stock_transfer')->default(true);
            $table->boolean('allow_production_issue')->default(false);
            $table->boolean('allow_finished_goods')->default(false);
            $table->boolean('allow_mixed_items')->default(true);
            $table->boolean('capacity_tracking')->default(false);
            $table->decimal('maximum_capacity', 14, 3)->nullable();
            $table->foreignId('capacity_unit_id')
                ->nullable()
                ->constrained('units')
                ->nullOnDelete();

            // Additional
            $table->integer('display_order')->default(0);
            $table->text('remarks')->nullable();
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

            $table->unique('location_code', 'uq_storage_locations_code');
            $table->unique(['warehouse_id', 'parent_scope_id', 'normalized_name'], 'uq_storage_locations_wh_parent_name');
            $table->unique('location_barcode', 'uq_storage_locations_barcode');
            $table->index(['warehouse_id', 'status', 'display_order'], 'idx_storage_locations_wh_status_order');
            $table->index(['warehouse_id', 'parent_location_id'], 'idx_storage_locations_wh_parent');
            $table->index(['location_type', 'status'], 'idx_storage_locations_type_status');
            $table->index('zone_code', 'idx_storage_locations_zone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_locations');
    }
};
