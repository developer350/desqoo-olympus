<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('serial_numbers', function (Blueprint $table): void {
            $table->string('serial_code', 40)->nullable()->after('id');
        });

        $rows = DB::table('serial_numbers')->orderBy('id')->get(['id']);
        foreach ($rows as $row) {
            DB::table('serial_numbers')
                ->where('id', $row->id)
                ->update(['serial_code' => sprintf('SN-%04d', $row->id)]);
        }

        Schema::table('serial_numbers', function (Blueprint $table): void {
            $table->unique('serial_code', 'uq_serial_numbers_serial_code');
        });
    }

    public function down(): void
    {
        Schema::table('serial_numbers', function (Blueprint $table): void {
            $table->dropUnique('uq_serial_numbers_serial_code');
            $table->dropColumn('serial_code');
        });
    }
};
