<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_statuses', function (Blueprint $table): void {
            $table->id();
            $table->string('status_code', 30);
            $table->string('status_name', 150);
            $table->string('normalized_name', 150);
            $table->text('description')->nullable();
            $table->string('status_color', 30)->default('#10B981');
            $table->integer('display_order')->default(0);
            $table->string('status', 20)->default('active');

            // Inventory Configuration
            $table->boolean('available_for_production')->default(false);
            $table->boolean('available_for_stock_issue')->default(false);
            $table->boolean('available_for_transfer')->default(false);
            $table->boolean('available_for_dispatch')->default(false);
            $table->boolean('allow_stock_reservation')->default(false);
            $table->boolean('requires_quality_inspection')->default(false);
            $table->boolean('requires_approval_to_release')->default(false);
            $table->boolean('allow_stock_adjustment')->default(false);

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

            $table->unique('status_code', 'uq_stock_statuses_code');
            $table->unique('normalized_name', 'uq_stock_statuses_normalized_name');
            $table->index(['status', 'display_order'], 'idx_stock_statuses_status_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_statuses');
    }
};
