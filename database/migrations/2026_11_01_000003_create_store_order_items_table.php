<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('store_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('store_orders')->cascadeOnDelete();
            $table->string('product_id', 50);
            $table->string('variant', 100);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 15, 2);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_order_items');
    }
};