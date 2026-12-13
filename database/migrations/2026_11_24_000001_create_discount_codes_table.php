<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('discount_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('title', 150)->default('کد تخفیف فعال‌سازی ویژه');
            $table->unsignedBigInteger('final_amount')->nullable()->comment('مبلغ نهایی پس از تخفیف به تومان');
            $table->unsignedBigInteger('discount_amount')->nullable()->comment('مبلغ کسر شده به تومان');
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // درج نمونه کد تخفیف VIZO300
        DB::table('discount_codes')->insert([
            'code'            => 'VIZO300',
            'title'           => 'کد تخفیف فعال‌سازی ویژه',
            'final_amount'    => 300000,
            'discount_amount' => 1200000,
            'max_uses'        => null,
            'used_count'      => 0,
            'expires_at'      => null,
            'is_active'       => true,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_codes');
    }
};