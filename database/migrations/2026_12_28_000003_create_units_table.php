<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table): void {
            $table->id();
            $table->string('unit_code', 30)->unique();
            $table->string('unit_name', 100);
            $table->string('normalized_name', 100)->unique('uq_units_normalized_name');
            $table->string('unit_symbol', 20);
            $table->string('normalized_symbol', 20)->unique('uq_units_normalized_symbol');
            $table->boolean('is_base_unit')->default(false);
            $table->foreignId('base_unit_id')
                ->nullable()
                ->constrained('units')
                ->restrictOnDelete();
            $table->decimal('conversion_factor', 24, 10)->default('1.0000000000');
            $table->boolean('is_variable_factor')->default(false);
            $table->unsignedTinyInteger('decimal_precision')->default(0);
            $table->boolean('allow_decimal_quantity')->default(false);
            $table->integer('display_order')->default(0);
            $table->text('description')->nullable();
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

            $table->index('base_unit_id', 'idx_units_base_unit_id');
            $table->index(['display_order', 'unit_name'], 'idx_units_order_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
