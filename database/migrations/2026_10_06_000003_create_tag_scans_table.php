<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tag_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('tag_code', 15)->index();
            $table->string('ip_address', 45)->nullable();
            $table->date('scanned_date')->index(); // برای سرعت بالا در فیلتر روز/هفته/ماه/سال
            $table->timestamps();

            // ایندکس ترکیبی برای محاسبات سریع داشبورد
            $table->index(['business_id', 'scanned_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tag_scans');
    }
};