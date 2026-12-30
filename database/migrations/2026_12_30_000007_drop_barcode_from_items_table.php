<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table): void {
            $table->dropIndex('idx_items_barcode');
            $table->dropColumn('barcode');
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table): void {
            $table->string('barcode', 100)->nullable()->after('internal_reference');
            $table->index('barcode', 'idx_items_barcode');
        });
    }
};
