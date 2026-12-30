<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_type_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_type_id')
                ->constrained('item_types')
                ->cascadeOnDelete();
            $table->string('action', 50);
            $table->text('description');
            $table->json('metadata')->nullable();
            $table->foreignId('performed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['item_type_id', 'created_at'], 'idx_it_activity_type_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_type_activity_logs');
    }
};
