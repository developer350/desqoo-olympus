<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table): void {
            $table->id();

            // Section A: Basic Information
            $table->string('item_code', 40);
            $table->string('item_name', 150);
            $table->string('normalized_name', 150);
            $table->string('short_name', 80)->nullable();
            $table->text('description')->nullable();
            $table->foreignId('item_category_id')
                ->constrained('item_categories')
                ->restrictOnDelete();
            $table->foreignId('item_type_id')
                ->constrained('item_types')
                ->restrictOnDelete();
            $table->string('item_image', 255)->nullable();
            $table->string('internal_reference', 100)->nullable();
            $table->string('barcode', 100)->nullable();
            $table->string('qr_code', 255)->nullable();
            $table->integer('display_order')->default(0);
            $table->text('remarks')->nullable();
            $table->string('status', 20)->default('active');

            // Section B: Unit Configuration
            $table->foreignId('stock_uom_id')
                ->nullable()
                ->constrained('units')
                ->restrictOnDelete();
            $table->foreignId('purchase_uom_id')
                ->nullable()
                ->constrained('units')
                ->restrictOnDelete();
            $table->foreignId('production_uom_id')
                ->nullable()
                ->constrained('units')
                ->restrictOnDelete();
            $table->foreignId('sales_uom_id')
                ->nullable()
                ->constrained('units')
                ->restrictOnDelete();
            $table->boolean('allow_decimal_quantity')->default(false);
            $table->unsignedTinyInteger('decimal_precision')->default(2);

            // Section C: Inventory Configuration
            $table->boolean('maintain_stock')->default(true);
            $table->boolean('allow_purchase')->default(true);
            $table->boolean('allow_stock_issue')->default(true);
            $table->boolean('allow_stock_transfer')->default(true);
            $table->boolean('allow_stock_adjustment')->default(true);
            $table->boolean('allow_negative_stock')->default(false);
            $table->boolean('track_batch_lot')->default(false);
            $table->boolean('track_serial_number')->default(false);
            $table->boolean('track_expiry_date')->default(false);
            $table->foreignId('default_stock_status_id')
                ->nullable()
                ->constrained('stock_statuses')
                ->restrictOnDelete();

            // Section D: Purchase Configuration
            $table->decimal('minimum_purchase_quantity', 15, 4)->nullable();
            $table->decimal('minimum_order_quantity', 15, 4)->nullable();
            $table->unsignedInteger('lead_time_days')->nullable();
            $table->unsignedBigInteger('preferred_supplier_id')->nullable();
            $table->text('purchase_description')->nullable();

            // Section E: Production Configuration (No BOM fields)
            $table->boolean('can_be_produced')->default(false);
            $table->boolean('can_be_used_in_production')->default(false);
            $table->boolean('production_issue_allowed')->default(false);
            $table->text('production_description')->nullable();

            // Section F: Stock Control
            $table->decimal('minimum_stock_level', 15, 4)->nullable();
            $table->decimal('maximum_stock_level', 15, 4)->nullable();
            $table->decimal('reorder_level', 15, 4)->nullable();
            $table->decimal('reorder_quantity', 15, 4)->nullable();
            $table->decimal('safety_stock', 15, 4)->nullable();
            $table->foreignId('default_warehouse_id')
                ->nullable()
                ->constrained('warehouses')
                ->restrictOnDelete();
            $table->foreignId('default_storage_location_id')
                ->nullable()
                ->constrained('storage_locations')
                ->restrictOnDelete();
            $table->foreignId('default_rack_id')
                ->nullable()
                ->constrained('warehouse_racks')
                ->restrictOnDelete();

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

            $table->unique('item_code', 'uq_items_code');
            $table->unique('normalized_name', 'uq_items_normalized_name');
            $table->index('barcode', 'idx_items_barcode');
            $table->index('internal_reference', 'idx_items_internal_reference');
            $table->index(['status', 'display_order'], 'idx_items_status_order');
            $table->index(['item_category_id', 'item_type_id'], 'idx_items_category_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
