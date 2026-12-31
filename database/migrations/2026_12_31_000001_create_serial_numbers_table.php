<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('serial_numbers', function (Blueprint $table): void {
            $table->id();

            // Basic
            $table->string('serial_number', 100);
            $table->string('normalized_serial_number', 100);
            $table->foreignId('item_id')
                ->constrained('items')
                ->restrictOnDelete();
            $table->string('internal_reference', 100)->nullable();
            $table->text('description')->nullable();
            $table->text('remarks')->nullable();
            $table->string('status', 20)->default('active');
            $table->string('lifecycle_status', 30)->default('created');

            // Inventory location & system-managed quantity
            $table->foreignId('warehouse_id')
                ->nullable()
                ->constrained('warehouses')
                ->restrictOnDelete();
            $table->foreignId('storage_location_id')
                ->nullable()
                ->constrained('storage_locations')
                ->restrictOnDelete();
            $table->foreignId('rack_id')
                ->nullable()
                ->constrained('warehouse_racks')
                ->restrictOnDelete();
            $table->foreignId('stock_status_id')
                ->nullable()
                ->constrained('stock_statuses')
                ->restrictOnDelete();
            $table->decimal('current_quantity', 15, 4)->default(0);

            // Purchase and tracking
            $table->date('manufacturing_date')->nullable();
            $table->date('purchase_date')->nullable();
            $table->date('received_date')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('supplier_name', 150)->nullable();
            $table->string('supplier_serial_reference', 120)->nullable();
            $table->date('warranty_start_date')->nullable();
            $table->date('warranty_end_date')->nullable();
            $table->date('expiry_date')->nullable();

            // Audit
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->unique('serial_number', 'uq_serial_numbers_serial_number');
            $table->unique('normalized_serial_number', 'uq_serial_numbers_normalized');
            $table->index('internal_reference', 'idx_serial_numbers_internal_ref');
            $table->index(['item_id', 'lifecycle_status'], 'idx_serial_numbers_item_lifecycle');
            $table->index(['warehouse_id', 'storage_location_id', 'rack_id'], 'idx_serial_numbers_location');
            $table->index(['status', 'lifecycle_status'], 'idx_serial_numbers_status_lifecycle');
            $table->index('warranty_end_date', 'idx_serial_numbers_warranty_end');
            $table->index('expiry_date', 'idx_serial_numbers_expiry');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_numbers');
    }
};
