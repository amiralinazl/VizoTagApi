<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('plugins', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('price')->default(0);
            $table->string('billing_type')->default('دائمی / یک‌بار پرداخت');
            $table->string('icon')->default('bi-puzzle-fill');
            $table->string('badge')->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('business_plugins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->onDelete('cascade');
            $table->string('plugin_key', 60)->index();
            $table->boolean('is_purchased')->default(true);
            $table->unsignedBigInteger('paid_amount')->default(0);
            $table->string('authority', 100)->nullable()->index();
            $table->timestamp('purchased_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'plugin_key']);
        });

        DB::table('plugins')->insert([
            'key'          => 'store_ordering',
            'title'        => 'ثبت سفارش و سبد خرید فروشگاهی',
            'subtitle'     => 'فروش مستقیم محصولات در صفحه عمومی با سبد خرید، نقشه لوکیشن و درگاه پرداخت',
            'description'  => 'با فعال‌سازی این افزونه، مشتریان می‌توانند مستقیماً از صفحه عمومی کسب‌وکار شما محصولات را به سبد خرید اضافه کرده، موقعیت مکانی خود را روی نقشه انتخاب و هزینه را به صورت آنلاین یا کارت‌به‌کارت پرداخت کنند.',
            'price'        => 490000,
            'billing_type' => 'دائمی / یک‌بار پرداخت',
            'icon'         => 'bi-bag-plus-fill',
            'badge'        => 'پرفروش‌ترین',
            'features'     => json_encode([
                'سبد خرید اختصاصی روی صفحه عمومی کسب‌وکار',
                'ثبت موقعیت مکانی دقیق مشتری روی نقشه',
                'پشتیبانی از کارت‌به‌کارت، درگاه اختصاصی و درگاه امن ویزوتگ',
                'مدیریت کامل وضعیت سفارش‌ها و تایید فیش در داشبورد',
            ], JSON_UNESCAPED_UNICODE),
            'is_active'    => true,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('business_plugins');
        Schema::dropIfExists('plugins');
    }
};