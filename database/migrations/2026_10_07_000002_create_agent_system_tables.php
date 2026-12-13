<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // اضافه کردن فیلدهای نمایندگی به جدول کاربران
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_agent')->default(false)->after('id');
            $table->integer('commission_rate')->default(0)->after('is_agent'); // درصد پورسانت
        });

        // ساخت جدول تاریخچه فروش نمایندگان
        Schema::create('agent_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->string('item_name'); // نام پلن یا محصول فروخته شده
            $table->bigInteger('total_amount'); // مبلغ کل فروش
            $table->bigInteger('agent_profit'); // سود نماینده
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_sales');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_agent', 'commission_rate']);
        });
    }
};