<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('sales')) {
            Schema::create('sales', function (Blueprint $table) {$table->id();
                $table->string('order_number', 50)->nullable()->unique();$table->string('customer_name', 150);
                $table->string('customer_phone', 20)->nullable();$table->foreignId('business_id')->nullable()->constrained('businesses')->nullOnDelete();
                $table->enum('item_type', ['card', 'stand', 'combo', 'subscription'])->default('card');$table->string('item_title', 150);
                $table->unsignedInteger('quantity')->default(1);$table->decimal('unit_price', 15, 2);
                $table->decimal('unit_cost', 15, 2)->default(0);$table->decimal('discount_amount', 15, 2)->default(0);
                // محاسبه خودکار مبلغ کل
                $table->decimal('total_amount', 15, 2)->virtualAs('(`quantity` * `unit_price`) - `discount_amount`');
                $table->enum('payment_method', ['card_to_card', 'gateway', 'cash', 'pos'])->default('card_to_card');
                $table->date('sold_at');$table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};