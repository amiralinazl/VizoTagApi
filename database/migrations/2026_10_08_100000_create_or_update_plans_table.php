<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // تنظیم ستون id به عنوان Primary Key و Auto Increment
        DB::statement('ALTER TABLE `plans` MODIFY `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY;');

        Schema::table('plans', function (Blueprint $table) {
            if (!Schema::hasColumn('plans', 'slug')) {
                $table->string('slug', 50)->nullable()->unique();
            }
            if (!Schema::hasColumn('plans', 'name')) {
                $table->string('name', 100)->nullable();
            }
            if (!Schema::hasColumn('plans', 'description')) {
                $table->text('description')->nullable();
            }
            if (!Schema::hasColumn('plans', 'base_price')) {
                $table->unsignedBigInteger('base_price')->default(0);
            }
            if (!Schema::hasColumn('plans', 'duration_days')) {
                $table->integer('duration_days')->default(30);
            }
            if (!Schema::hasColumn('plans', 'discount_percent')) {
                $table->integer('discount_percent')->default(0);
            }
            if (!Schema::hasColumn('plans', 'popular')) {
                $table->boolean('popular')->default(false);
            }
            if (!Schema::hasColumn('plans', 'max_products')) {
                $table->integer('max_products')->default(10);
            }
            if (!Schema::hasColumn('plans', 'max_services')) {
                $table->integer('max_services')->default(5);
            }
            if (!Schema::hasColumn('plans', 'max_customers')) {
                $table->integer('max_customers')->default(50);
            }
            if (!Schema::hasColumn('plans', 'theme_access')) {
                $table->string('theme_access', 20)->default('basic');
            }
            if (!Schema::hasColumn('plans', 'features')) {
                $table->json('features')->nullable();
            }
            if (!Schema::hasColumn('plans', 'is_active')) {
                $table->boolean('is_active')->default(true);
            }
        });
    }

    public function down(): void
    {
    }
};