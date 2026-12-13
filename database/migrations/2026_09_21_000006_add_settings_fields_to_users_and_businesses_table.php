<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('phone');
            $table->string('national_code', 10)->nullable()->after('username');
            $table->timestamp('last_password_change_at')->nullable()->after('password');
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->string('theme')->default('blue')->after('plan');
            $table->boolean('is_public')->default(true)->after('theme');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['username', 'national_code', 'last_password_change_at']);
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['theme', 'is_public']);
        });
    }
};