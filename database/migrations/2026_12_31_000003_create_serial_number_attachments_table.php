<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('serial_number_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('serial_number_id')
                ->constrained('serial_numbers')
                ->cascadeOnDelete();
            $table->string('file_name', 255);
            $table->string('file_path', 500);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->foreignId('uploaded_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index('serial_number_id', 'idx_sn_attachments_serial');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_number_attachments');
    }
};
