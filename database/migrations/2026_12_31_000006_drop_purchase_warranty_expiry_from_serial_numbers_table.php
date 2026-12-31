<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('serial_numbers', function (Blueprint $table): void {
            $table->dropIndex('idx_serial_numbers_warranty_end');
            $table->dropIndex('idx_serial_numbers_expiry');
            $table->dropColumn([
                'manufacturing_date',
                'purchase_date',
                'received_date',
                'supplier_id',
                'supplier_name',
                'supplier_serial_reference',
                'warranty_start_date',
                'warranty_end_date',
                'expiry_date',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('serial_numbers', function (Blueprint $table): void {
            $table->date('manufacturing_date')->nullable();
            $table->date('purchase_date')->nullable();
            $table->date('received_date')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('supplier_name', 150)->nullable();
            $table->string('supplier_serial_reference', 120)->nullable();
            $table->date('warranty_start_date')->nullable();
            $table->date('warranty_end_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->index('warranty_end_date', 'idx_serial_numbers_warranty_end');
            $table->index('expiry_date', 'idx_serial_numbers_expiry');
        });
    }
};
