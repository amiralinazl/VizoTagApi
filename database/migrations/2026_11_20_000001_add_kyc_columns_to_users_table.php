<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'kyc_step')) {
                $table->unsignedTinyInteger('kyc_step')->default(1)->comment('1: کسب‌وکار، 2: هویت، 3: پرداخت، 4: تکمیل‌شده');
            }
            if (!Schema::hasColumn('users', 'is_verified')) {
                $table->boolean('is_verified')->default(false);
            }
            if (!Schema::hasColumn('users', 'birth_date')) {
                $table->string('birth_date', 15)->nullable();
            }
            if (!Schema::hasColumn('users', 'city')) {
                $table->string('city', 100)->nullable();
            }
            if (!Schema::hasColumn('users', 'accepted_rules_at')) {
                $table->timestamp('accepted_rules_at')->nullable();
            }
            if (!Schema::hasColumn('users', 'national_code')) {
                $table->string('national_code', 10)->nullable();
            }
            if (!Schema::hasColumn('users', 'full_name')) {
                $table->string('full_name', 150)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['kyc_step', 'is_verified', 'birth_date', 'city', 'accepted_rules_at']);
        });
    }
};