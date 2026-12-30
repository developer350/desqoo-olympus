<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table): void {
            $table->string('hsn_code', 30)->nullable()->after('internal_reference');
            $table->index('hsn_code', 'idx_items_hsn_code');
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table): void {
            $table->dropIndex('idx_items_hsn_code');
            $table->dropColumn('hsn_code');
        });
    }
};
