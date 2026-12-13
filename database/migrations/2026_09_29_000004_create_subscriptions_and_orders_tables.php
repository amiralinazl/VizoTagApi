<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ۱. جدول پلن‌ها
        if (!Schema::hasTable('plans')) {
            Schema::create('plans', function (Blueprint $table) {
                $table->string('id', 50)->primary(); // normal, professional, special
                $table->string('name', 190);
                $table->unsignedBigInteger('price')->default(0);
                $table->unsignedInteger('duration_days')->default(30);
                $table->unsignedInteger('product_limit')->default(5);
                $table->unsignedInteger('service_limit')->default(5);
                $table->unsignedInteger('customer_limit')->default(50);
                $table->timestamps();
            });

            // ثبت رکوردهای پیش‌فرض پلن‌ها
            DB::table('plans')->insert([
                [
                    'id'             => 'normal',
                    'name'           => 'پلن عادی رایگان',
                    'price'          => 0,
                    'duration_days'  => 365,
                    'product_limit'  => 5,
                    'service_limit'  => 3,
                    'customer_limit' => 50,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ],
                [
                    'id'             => 'professional',
                    'name'           => 'پلن حرفه‌ای ۳۰ روزه',
                    'price'          => 399000,
                    'duration_days'  => 30,
                    'product_limit'  => 50,
                    'service_limit'  => 20,
                    'customer_limit' => 500,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ],
                [
                    'id'             => 'special',
                    'name'           => 'پلن اختصاصی / تجاری ۳۰ روزه',
                    'price'          => 899000,
                    'duration_days'  => 30,
                    'product_limit'  => 200,
                    'service_limit'  => 100,
                    'customer_limit' => 5000,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ],
            ]);
        }

        // ۲. جدول اشتراک‌های فعال کسب‌وکارها
        if (!Schema::hasTable('subscriptions')) {
            Schema::create('subscriptions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id')->index();
                $table->string('plan_id', 50)->default('normal');
                $table->timestamp('started_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->enum('status', ['active', 'expired', 'canceled'])->default('active');
                $table->timestamps();
            });
        }

        // ۳. جدول سفارش‌ها و فاکتورها
        if (!Schema::hasTable('orders')) {
            Schema::create('orders', function (Blueprint $table) {
                $table->string('id', 50)->primary(); // e.g. INV-1024
                $table->unsignedBigInteger('business_id')->index();
                $table->string('plan_id', 50);
                $table->unsignedBigInteger('amount')->default(0);
                $table->unsignedBigInteger('discount_amount')->default(0);
                $table->unsignedBigInteger('vat_amount')->default(0);
                $table->string('authority')->nullable();
                $table->string('tracking_code')->nullable();
                $table->enum('status', ['pending', 'success', 'failed'])->default('pending');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
    }
};