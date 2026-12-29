<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_status_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_status_id')
                ->constrained('stock_statuses')
                ->cascadeOnDelete();
            $table->string('action', 50);
            $table->text('description');
            $table->json('metadata')->nullable();
            $table->foreignId('performed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['stock_status_id', 'created_at'], 'idx_ss_activity_status_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_status_activity_logs');
    }
};
