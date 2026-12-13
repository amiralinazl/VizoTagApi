<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('store_order_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained('businesses')->onDelete('cascade');
            $table->boolean('enable_card_to_card')->default(true);
            $table->string('card_instructions')->nullable();
            $table->boolean('enable_custom_gateway')->default(false);
            $table->string('custom_gateway_provider', 40)->nullable();
            $table->string('custom_gateway_merchant')->nullable();
            $table->boolean('enable_vizotag_gateway')->default(false);
            $table->string('settlement_sheba', 26)->nullable();
            $table->timestamps();
        });

        Schema::create('business_store_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_code', 30)->unique();
            $table->foreignId('business_id')->constrained('businesses')->onDelete('cascade');
            $table->string('customer_name');
            $table->string('customer_phone', 15)->index();
            $table->text('address');
            $table->string('postal_code', 15)->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedBigInteger('total_amount');
            $table->string('payment_method', 30)->nullable(); // card_to_card | custom_gateway | vizotag_gateway
            $table->string('payment_status', 30)->default('awaiting_payment'); // awaiting_payment | receipt_uploaded | paid | rejected
            $table->string('order_status', 30)->default('pending'); // pending | confirmed | shipped | delivered | cancelled
            $table->string('receipt_text')->nullable();
            $table->string('receipt_image')->nullable();
            $table->string('authority', 100)->nullable()->index();
            $table->string('reference_id', 100)->nullable();
            $table->unsignedBigInteger('vizotag_fee')->default(0);
            $table->boolean('is_settled')->default(false);
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('business_store_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_store_order_id')->constrained('business_store_orders')->onDelete('cascade');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('name');
            $table->unsignedBigInteger('price');
            $table->unsignedInteger('quantity');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_store_order_items');
        Schema::dropIfExists('business_store_orders');
        Schema::dropIfExists('store_order_settings');
    }
};