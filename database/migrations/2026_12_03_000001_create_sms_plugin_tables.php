<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ۱. جدول تنظیمات و تعرفه‌های سراسری پیامک (قابل ویرایش توسط ادمین)
        Schema::create('sms_global_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('owner_new_order_price')->default(1000);      // تعرفه پیامک ثبت سفارش برای مسئول فروشگاه (تومان)
            $table->unsignedInteger('customer_new_order_price')->default(1000);   // تعرفه پیامک ثبت سفارش برای مشتری (تومان)
            $table->unsignedInteger('customer_order_status_price')->default(1000);// تعرفه پیامک تغییر وضعیت سفارش برای مشتری (تومان)
            $table->unsignedInteger('promotional_sms_price')->default(1200);      // تعرفه هر پیامک تبلیغاتی باشگاه مشتریان (تومان)
            $table->unsignedInteger('min_topup_amount')->default(50000);          // حداقل مبلغ شارژ کیف پول (تومان)
            $table->unsignedBigInteger('owner_new_order_template_id')->nullable();
            $table->unsignedBigInteger('customer_new_order_template_id')->nullable();
            $table->unsignedBigInteger('customer_status_template_id')->nullable();
            $table->string('line_number', 30)->nullable();
            $table->timestamps();
        });

        // درج رکورد پیش‌فرض تعرفه‌ها برای پنل ادمین
        DB::table('sms_global_settings')->insert([
            'owner_new_order_price'       => 1000,
            'customer_new_order_price'    => 1000,
            'customer_order_status_price' => 1000,
            'promotional_sms_price'       => 1200,
            'min_topup_amount'            => 50000,
            'created_at'                  => now(),
            'updated_at'                  => now(),
        ]);

        // ۲. جدول کیف پول و تنظیمات پیامک هر کسب‌وکار
        Schema::create('sms_plugin_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('wallet_balance')->default(0); // موجودی کیف پول به تومان
            $table->string('owner_phone', 15)->nullable();            // شماره موبایل مسئول فروشگاه جهت دریافت پیامک سفارش
            $table->boolean('notify_owner_on_new_order')->default(true);
            $table->boolean('notify_customer_on_new_order')->default(true);
            $table->boolean('notify_customer_on_order_status')->default(true);
            $table->timestamps();
        });

        // ۳. جدول تراکنش‌های کیف پول پیامک (شارژ آنلاین و کسر هزینه پیامک‌ها)
        Schema::create('sms_wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->enum('type', ['topup', 'deduct', 'refund']); // topup: شارژ، deduct: کسر بابت پیامک
            $table->unsignedBigInteger('amount');                // مبلغ به تومان
            $table->unsignedBigInteger('balance_after')->default(0);
            $table->enum('status', ['pending', 'paid', 'failed'])->default('paid');
            $table->string('event_type', 60)->nullable();        // owner_new_order | customer_new_order | customer_order_status | wallet_topup
            $table->string('authority', 100)->nullable()->index();
            $table->string('reference_id', 100)->nullable();
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        // ۴. جدول لاگ پیامک‌های ارسالی کسب‌وکار
        Schema::create('sms_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->string('recipient_phone', 20);
            $table->string('event_type', 60); // owner_new_order | customer_new_order | customer_order_status | promotional
            $table->text('message_text')->nullable();
            $table->unsignedInteger('cost')->default(0); // مبلغ کسر شده به تومان
            $table->enum('status', ['sent', 'failed'])->default('sent');
            $table->string('provider_response', 500)->nullable();
            $table->timestamps();
        });

        // ۵. ثبت خودکار افزونه پیامک در کاتالوگ plugins (در صورت عدم وجود)
        if (Schema::hasTable('plugins')) {
            $exists = DB::table('plugins')->where('key', 'sms_notification')->exists();
            if (!$exists) {
                DB::table('plugins')->insert([
                    'key'          => 'sms_notification',
                    'title'        => 'اطلاع‌رسانی پیامکی و کیف پول پیامک',
                    'subtitle'     => 'ارسال خودکار پیامک ثبت و وضعیت سفارش به مشتری و مدیر فروشگاه',
                    'description'  => 'با فعال‌سازی این افزونه، کیف پول پیامکی اختصاصی برای کسب‌وکار شما فعال می‌شود و پیامک‌های ثبت سفارش و تغییر وضعیت سفارش به‌صورت خودکار ارسال می‌گردند.',
                    'price'        => 0,
                    'billing_type' => 'شارژ کیف پول (مصرفی)',
                    'icon'         => 'bi-chat-dots-fill',
                    'badge'        => 'کاربردی',
                    'is_active'    => true,
                    'features'     => json_encode([
                        'ارسال خودکار پیامک ثبت سفارش جدید به مسئول فروشگاه',
                        'ارسال خودکار پیامک تایید ثبت سفارش به مشتری',
                        'ارسال خودکار پیامک تغییر وضعیت سفارش به مشتری',
                        'کیف پول اختصاصی با قابلیت شارژ آنلاین',
                    ], JSON_UNESCAPED_UNICODE),
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_logs');
        Schema::dropIfExists('sms_wallet_transactions');
        Schema::dropIfExists('sms_plugin_settings');
        Schema::dropIfExists('sms_global_settings');
    }
};
