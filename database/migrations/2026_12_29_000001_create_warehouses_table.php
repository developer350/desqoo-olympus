<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table): void {
            $table->id();
            $table->string('warehouse_code', 30)->unique();
            $table->string('warehouse_name', 150);
            $table->string('normalized_name', 150)->unique('uq_warehouses_normalized_name');
            $table->string('warehouse_type', 40)->default('general');
            $table->text('description')->nullable();

            // Address
            $table->string('address_line_1', 255)->nullable();
            $table->string('address_line_2', 255)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('pin_code', 20)->nullable();

            // Contact
            $table->string('contact_person', 150)->nullable();
            $table->string('contact_number', 30)->nullable();
            $table->string('email', 150)->nullable();

            // Configuration flags
            $table->boolean('allow_stock_receipt')->default(true);
            $table->boolean('allow_stock_issue')->default(true);
            $table->boolean('allow_stock_transfer')->default(true);
            $table->boolean('allow_production_issue')->default(false);
            $table->boolean('allow_finished_goods_storage')->default(false);
            $table->boolean('allow_negative_stock')->default(false);
            $table->boolean('is_default')->default(false);
            $table->boolean('track_storage_locations')->default(false);
            $table->boolean('track_rack_shelf_bin')->default(false);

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

            $table->index(['status', 'warehouse_type'], 'idx_wh_status_type');
            $table->index(['is_default', 'status'], 'idx_wh_default_status');
            $table->index(['display_order', 'warehouse_name'], 'idx_wh_order_name');
            $table->index(['country', 'state', 'city'], 'idx_wh_location');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouses');
    }
};
