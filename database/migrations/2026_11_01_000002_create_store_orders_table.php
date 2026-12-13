<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('store_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 50)->unique();
            $table->string('customer_name', 150);
            $table->string('national_code', 10)->index();
            $table->string('phone', 15);
            $table->string('province', 50);
            $table->string('postal_code', 10)->nullable();
            $table->text('address');
            $table->text('notes')->nullable();
            $table->decimal('subtotal_amount', 15, 2);
            $table->decimal('shipping_fee', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2);
            $table->enum('status', ['pending_payment', 'paid', 'failed', 'shipped', 'delivered', 'canceled'])->default('pending_payment');
            $table->string('authority', 100)->nullable();
            $table->string('reference_id', 100)->nullable();
            $table->string('postal_tracking_code', 50)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_orders');
    }
};