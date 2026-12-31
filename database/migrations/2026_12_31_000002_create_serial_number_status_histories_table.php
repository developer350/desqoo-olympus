<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('serial_number_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('serial_number_id')
                ->constrained('serial_numbers')
                ->cascadeOnDelete();
            $table->string('from_lifecycle_status', 30)->nullable();
            $table->string('to_lifecycle_status', 30);
            $table->foreignId('from_warehouse_id')
                ->nullable()
                ->constrained('warehouses')
                ->nullOnDelete();
            $table->foreignId('to_warehouse_id')
                ->nullable()
                ->constrained('warehouses')
                ->nullOnDelete();
            $table->foreignId('from_storage_location_id')
                ->nullable()
                ->constrained('storage_locations')
                ->nullOnDelete();
            $table->foreignId('to_storage_location_id')
                ->nullable()
                ->constrained('storage_locations')
                ->nullOnDelete();
            $table->foreignId('from_rack_id')
                ->nullable()
                ->constrained('warehouse_racks')
                ->nullOnDelete();
            $table->foreignId('to_rack_id')
                ->nullable()
                ->constrained('warehouse_racks')
                ->nullOnDelete();
            $table->foreignId('from_stock_status_id')
                ->nullable()
                ->constrained('stock_statuses')
                ->nullOnDelete();
            $table->foreignId('to_stock_status_id')
                ->nullable()
                ->constrained('stock_statuses')
                ->nullOnDelete();
            $table->string('reason', 255)->nullable();
            $table->text('remarks')->nullable();
            $table->string('reference_type', 80)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('changed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['serial_number_id', 'created_at'], 'idx_sn_status_history_serial_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_number_status_histories');
    }
};
