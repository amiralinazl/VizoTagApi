<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            // اضافه کردن ستون plan_id به عنوان nullable
            if (!Schema::hasColumn('coupons', 'plan_id')) {
                $table->string('plan_id')->nullable()->after('discount_percent');
            }
        });
    }

    public function down(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            if (Schema::hasColumn('coupons', 'plan_id')) {
                $table->dropColumn('plan_id');
            }
        });
    }
};