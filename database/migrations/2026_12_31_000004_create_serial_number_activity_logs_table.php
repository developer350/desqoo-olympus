<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('serial_number_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('serial_number_id')
                ->constrained('serial_numbers')
                ->cascadeOnDelete();
            $table->string('action', 60);
            $table->text('description')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->foreignId('performed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['serial_number_id', 'created_at'], 'idx_sn_activity_serial_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_number_activity_logs');
    }
};
