<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_location_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('storage_location_id')
                ->constrained('storage_locations')
                ->cascadeOnDelete();
            $table->string('action', 50);
            $table->text('description');
            $table->json('metadata')->nullable();
            $table->foreignId('performed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['storage_location_id', 'created_at'], 'idx_sl_activity_loc_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_location_activity_logs');
    }
};
