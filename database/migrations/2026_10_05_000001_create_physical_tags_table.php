<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('physical_tags', function (Blueprint $table) {
            $table->id();
            $table->string('tag_code', 10)->unique()->index(); // کدی که روی کارت چاپ/رایت شده
            $table->string('activation_code', 8)->nullable(); // کد فعال‌سازی محرمانه پشت کارت/بسته‌بندی
            $table->foreignId('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->enum('status', ['unassigned', 'active', 'suspended'])->default('unassigned');
            $table->string('batch_number', 50)->nullable(); // شماره بچ چاپ (مثلا BATCH-2026-01)
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('physical_tags');
    }
};