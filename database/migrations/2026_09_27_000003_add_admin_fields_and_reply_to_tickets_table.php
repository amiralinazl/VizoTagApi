<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // اضافه کردن فیلدهای نقش و نام‌کاربری ادمین و فیلد VIP
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'username')) {
                $table->string('username', 100)->nullable()->unique()->after('name');
            }
            if (!Schema::hasColumn('users', 'role')) {
                $table->string('role', 20)->default('user')->after('password');
            }
        });

        Schema::table('businesses', function (Blueprint $table) {
            if (!Schema::hasColumn('businesses', 'is_vip')) {
                $table->boolean('is_vip')->default(false)->after('plan');
            }
        });

        // افزودن ستون پاسخ ادمین به جدول تیکت‌های موجود
        Schema::table('tickets', function (Blueprint $table) {
            if (!Schema::hasColumn('tickets', 'admin_reply')) {
                $table->text('admin_reply')->nullable()->after('message');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn('admin_reply');
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('is_vip');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['username', 'role']);
        });
    }
};