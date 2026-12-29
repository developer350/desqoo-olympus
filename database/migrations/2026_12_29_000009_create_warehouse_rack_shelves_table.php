<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_rack_shelves', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rack_id')
                ->constrained('warehouse_racks')
                ->cascadeOnDelete();
            $table->string('shelf_code', 40);
            $table->string('shelf_name', 120);
            $table->unsignedSmallInteger('level_number')->default(1);
            $table->decimal('max_weight', 14, 3)->nullable();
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

            $table->unique(['rack_id', 'shelf_code'], 'uq_rack_shelf_code');
            $table->index(['rack_id', 'status', 'display_order'], 'idx_rack_shelf_status_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_rack_shelves');
    }
};
