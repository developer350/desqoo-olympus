<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_types', function (Blueprint $table): void {
            $table->id();
            $table->string('item_type_code', 30);
            $table->string('item_type_name', 150);
            $table->string('normalized_name', 150);
            $table->string('system_key', 50)->nullable();
            $table->text('description')->nullable();
            $table->string('status_color', 30)->default('#3B82F6');
            $table->integer('display_order')->default(0);
            $table->string('status', 20)->default('active');

            // Inventory Configuration (9 booleans)
            $table->boolean('maintain_stock')->default(true);
            $table->boolean('allow_purchase')->default(true);
            $table->boolean('allow_production')->default(false);
            $table->boolean('allow_stock_issue')->default(true);
            $table->boolean('allow_stock_transfer')->default(true);
            $table->boolean('allow_stock_adjustment')->default(true);
            $table->boolean('allow_negative_stock')->default(false);
            $table->boolean('track_batch_lot')->default(false);
            $table->boolean('track_serial_number')->default(false);

            // Production & BOM Configuration (4 booleans)
            $table->boolean('can_be_used_as_bom_component')->default(false);
            $table->boolean('can_be_produced')->default(false);
            $table->boolean('can_be_used_in_production')->default(false);
            $table->boolean('can_be_dispatched')->default(false);

            // Additional
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->unique('item_type_code', 'uq_item_types_code');
            $table->unique('normalized_name', 'uq_item_types_normalized_name');
            $table->unique('system_key', 'uq_item_types_system_key');
            $table->index(['status', 'display_order'], 'idx_item_types_status_order');
            $table->index(['display_order', 'item_type_name'], 'idx_item_types_order_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_types');
    }
};
