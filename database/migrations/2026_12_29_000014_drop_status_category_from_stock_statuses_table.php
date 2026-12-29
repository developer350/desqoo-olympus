<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('stock_statuses', 'status_category')) {
            Schema::table('stock_statuses', function (Blueprint $table): void {
                if (Schema::hasIndex('stock_statuses', 'idx_stock_statuses_category_status')) {
                    $table->dropIndex('idx_stock_statuses_category_status');
                }
                $table->dropColumn('status_category');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('stock_statuses', 'status_category')) {
            Schema::table('stock_statuses', function (Blueprint $table): void {
                $table->string('status_category', 40)->nullable()->after('normalized_name');
                $table->index(['status_category', 'status'], 'idx_stock_statuses_category_status');
            });
        }
    }
};
