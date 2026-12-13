<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->integer('discount_percent'); // درصد تخفیف (مثلاً 50)
            $table->integer('max_uses')->nullable(); // حداکثر ظرفیت استفاده
            $table->integer('used_count')->default(0); // تعداد دفعات استفاده شده
            $table->date('expires_at')->nullable(); // تاریخ انقضا
            $table->boolean('is_active')->default(true); // وضعیت فعال بودن
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupons');
    }
};