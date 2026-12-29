<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_rack_bins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rack_id')
                ->constrained('warehouse_racks')
                ->cascadeOnDelete();
            $table->foreignId('shelf_id')
                ->nullable()
                ->constrained('warehouse_rack_shelves')
                ->nullOnDelete();
            $table->string('bin_code', 40);
            $table->string('bin_name', 120);
            $table->string('bin_barcode', 100)->nullable();
            $table->decimal('max_capacity', 14, 3)->nullable();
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

            $table->unique(['rack_id', 'bin_code'], 'uq_rack_bin_code');
            $table->index(['rack_id', 'shelf_id', 'status'], 'idx_rack_bin_shelf_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_rack_bins');
    }
};
