<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')
                ->constrained('items')
                ->cascadeOnDelete();
            $table->string('action', 50);
            $table->text('description');
            $table->json('metadata')->nullable();
            $table->foreignId('performed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['item_id', 'created_at'], 'idx_item_activity_item_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_activity_logs');
    }
};
