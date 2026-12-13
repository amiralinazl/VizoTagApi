<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ۱. تغییر نام جدول sms_plugin_settings به business_sms_settings
        if (Schema::hasTable('sms_plugin_settings') && !Schema::hasTable('business_sms_settings')) {
            Schema::rename('sms_plugin_settings', 'business_sms_settings');
        }

        // اطمینان از وجود جدول business_sms_settings و اصلاح نوع ستون‌ها
        if (!Schema::hasTable('business_sms_settings')) {
            Schema::create('business_sms_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('business_id')->unique()->constrained('businesses')->cascadeOnDelete();
                $table->bigInteger('wallet_balance')->default(0);
                $table->string('owner_phone', 20)->nullable();
                $table->boolean('notify_owner_on_new_order')->default(true);
                $table->boolean('notify_customer_on_new_order')->default(true);
                $table->boolean('notify_customer_on_order_status')->default(true);
                $table->timestamps();
            });
        } else {
            Schema::table('business_sms_settings', function (Blueprint $table) {
                $table->string('owner_phone', 20)->nullable()->change();
                $table->bigInteger('wallet_balance')->default(0)->change();
            });
        }

        // ۲. اصلاح جدول sms_global_settings
        if (Schema::hasTable('sms_global_settings')) {
            Schema::table('sms_global_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('sms_global_settings', 'cost_per_sms')) {
                    $table->unsignedBigInteger('cost_per_sms')->default(1500)->after('id');
                }
                if (!Schema::hasColumn('sms_global_settings', 'min_charge_amount')) {
                    $table->unsignedBigInteger('min_charge_amount')->default(50000)->after('cost_per_sms');
                }
                if (!Schema::hasColumn('sms_global_settings', 'is_plugin_enabled')) {
                    $table->boolean('is_plugin_enabled')->default(true);
                }

                // تغییر نوع template_id ها به string
                $table->string('owner_new_order_template_id', 100)->nullable()->change();
                $table->string('customer_new_order_template_id', 100)->nullable()->change();
                $table->string('customer_status_template_id', 100)->nullable()->change();
            });

            // انتقال مقادیر از ستون‌های قبلی در صورت وجود
            if (Schema::hasColumn('sms_global_settings', 'owner_new_order_price')) {
                DB::statement('UPDATE sms_global_settings SET cost_per_sms = owner_new_order_price WHERE owner_new_order_price IS NOT NULL');
            }
            if (Schema::hasColumn('sms_global_settings', 'min_topup_amount')) {
                DB::statement('UPDATE sms_global_settings SET min_charge_amount = min_topup_amount WHERE min_topup_amount IS NOT NULL');
            }
        }

        // ۳. بازسازی استاندارد جدول sms_wallet_transactions (چون enum داشت و هنوز داده‌ای ندارد)
        Schema::dropIfExists('sms_wallet_transactions');
        Schema::create('sms_wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('type', 30); // charge | sms_deduct | admin_adjust
            $table->bigInteger('amount');
            $table->bigInteger('balance_after')->default(0);
            $table->string('status', 30)->default('pending'); // pending | paid | failed | completed
            $table->string('gateway', 50)->nullable();
            $table->string('authority', 100)->nullable()->index();
            $table->string('ref_id', 100)->nullable();
            $table->string('description', 255)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'status']);
        });

        // ۴. بازسازی استاندارد جدول sms_logs
        Schema::dropIfExists('sms_logs');
        Schema::create('sms_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->string('recipient_type', 20); // owner | customer
            $table->string('event', 50);          // new_order | status_change
            $table->string('mobile', 20);
            $table->string('template_id', 100)->nullable();
            $table->unsignedBigInteger('cost')->default(0);
            $table->string('status', 20)->default('pending'); // sent | failed
            $table->string('provider_message_id', 100)->nullable();
            $table->text('provider_response')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'created_at']);
        });
    }

    public function down(): void
    {
        // نیازی به بازگشت به ساختار ناقص قبلی نیست
    }
};
