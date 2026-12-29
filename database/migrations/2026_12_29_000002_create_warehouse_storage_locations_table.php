<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_storage_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_id')
                ->constrained('warehouses')
                ->cascadeOnDelete();
            $table->string('location_code', 30);
            $table->string('location_name', 120);
            $table->string('normalized_name', 120);
            $table->string('location_type', 40)->default('zone');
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

            $table->unique(['warehouse_id', 'location_code'], 'uq_wh_loc_code');
            $table->unique(['warehouse_id', 'normalized_name'], 'uq_wh_loc_norm_name');
            $table->index(['warehouse_id', 'status', 'display_order'], 'idx_wh_loc_status_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_storage_locations');
    }
};
