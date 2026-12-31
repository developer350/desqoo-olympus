<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('serial_numbers', function (Blueprint $table): void {
            $table->dropIndex('idx_serial_numbers_status_lifecycle');
            $table->dropColumn('status');
        });
    }

    public function down(): void
    {
        Schema::table('serial_numbers', function (Blueprint $table): void {
            $table->string('status', 20)->default('active')->after('remarks');
            $table->index(['status', 'lifecycle_status'], 'idx_serial_numbers_status_lifecycle');
        });
    }
};
