<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('category_code', 30)->unique();
            $table->string('category_name', 100);
            $table->string('normalized_name', 100)->unique('uq_uc_normalized_name');
            $table->text('description')->nullable();
            $table->boolean('allows_standard_conversion')->default(true);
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

            $table->index(['status', 'display_order'], 'idx_uc_status_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_categories');
    }
};
