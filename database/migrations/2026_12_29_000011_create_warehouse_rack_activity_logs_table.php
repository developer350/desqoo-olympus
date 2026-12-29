<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_rack_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rack_id')
                ->constrained('warehouse_racks')
                ->cascadeOnDelete();
            $table->string('action', 50);
            $table->text('description');
            $table->json('metadata')->nullable();
            $table->foreignId('performed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['rack_id', 'created_at'], 'idx_rack_activity_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_rack_activity_logs');
    }
};
