<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_sales', function (Blueprint $table) {
            // برای ثبت دستی نام کسب‌وکار وقتی business_id نداریم
            $table->string('manual_business_name')->nullable()->after('business_id');
            // برای ذخیره کدهای تگ
            $table->string('tag_codes')->nullable()->after('item_name');
        });
    }

    public function down(): void
    {
        Schema::table('agent_sales', function (Blueprint $table) {
            $table->dropColumn(['manual_business_name', 'tag_codes']);
        });
    }
};