<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ۱. افزودن ستون layout به جدول کسب‌وکارها
        Schema::table('businesses', function (Blueprint $table) {
            if (!Schema::hasColumn('businesses', 'layout')) {
                $table->string('layout', 30)->default('vcard')->after('theme');
            }
        });

        // ۲. افزودن ستون is_featured به جدول محصولات
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'is_featured')) {
                $table->boolean('is_featured')->default(false)->after('price');
            }
        });

        // ۳. اطمینان از وجود ستون‌های احراز هویت ۳ مرحله‌ای در جدول کاربران
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'national_code')) {
                $table->string('national_code', 10)->nullable()->after('phone');
            }
            if (!Schema::hasColumn('users', 'birth_date')) {
                $table->string('birth_date', 15)->nullable()->after('national_code');
            }
            if (!Schema::hasColumn('users', 'kyc_step')) {
                $table->unsignedTinyInteger('kyc_step')->default(1)->after('birth_date');
            }
            if (!Schema::hasColumn('users', 'is_verified')) {
                $table->boolean('is_verified')->default(false)->after('kyc_step');
            }
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            if (Schema::hasColumn('businesses', 'layout')) {
                $table->dropColumn('layout');
            }
        });

        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'is_featured')) {
                $table->dropColumn('is_featured');
            }
        });
    }
};