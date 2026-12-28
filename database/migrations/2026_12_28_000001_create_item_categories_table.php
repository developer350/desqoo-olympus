<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('category_code', 30)->unique();
            $table->string('category_name', 150);
            $table->string('normalized_name', 150);
            $table->foreignId('parent_id')
                ->nullable()
                ->constrained('item_categories')
                ->restrictOnDelete();
            $table->text('description')->nullable();
            $table->string('category_image', 255)->nullable();
            $table->string('default_item_type', 50)->nullable();
            $table->unsignedBigInteger('default_unit_id')->nullable();
            if (Schema::hasTable('units')) {
                $table->foreign('default_unit_id')
                    ->references('id')
                    ->on('units')
                    ->nullOnDelete();
            }
            $table->boolean('track_inventory')->default(true);
            $table->boolean('allow_batch_tracking')->default(false);
            $table->boolean('allow_serial_tracking')->default(false);
            $table->boolean('allow_variants')->default(false);
            $table->integer('category_level')->default(1);
            $table->integer('display_order')->default(0);
            $table->text('remarks')->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['parent_id', 'deleted_at', 'normalized_name'], 'idx_ic_parent_deleted_norm');
            $table->index(['deleted_at', 'status', 'default_item_type'], 'idx_ic_deleted_status_type');
            $table->index(['deleted_at', 'category_level', 'display_order'], 'idx_ic_deleted_level_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_categories');
    }
};
