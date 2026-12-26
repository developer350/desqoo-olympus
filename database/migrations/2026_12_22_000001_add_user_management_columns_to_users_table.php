<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 32)->default('operator')->after('password');
            $table->boolean('is_active')->default(true)->after('role');
            $table->boolean('is_system')->default(false)->after('is_active');
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
            $table->unsignedInteger('session_version')->default(1)->after('last_login_at');
            $table->softDeletes();

            $table->index(['deleted_at', 'is_active', 'role'], 'users_deleted_active_role_idx');
            $table->index('last_login_at', 'users_last_login_at_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_deleted_active_role_idx');
            $table->dropIndex('users_last_login_at_idx');

            $table->dropSoftDeletes();
            $table->dropColumn(['role', 'is_active', 'is_system', 'last_login_at', 'session_version']);
        });
    }
};
