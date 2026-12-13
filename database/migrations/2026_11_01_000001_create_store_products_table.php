<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('store_products', function (Blueprint $table) {
            $table->string('id', 50)->primary();
            $table->string('title', 150);
            $table->decimal('price', 15, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::table('store_products')->insert([
            ['id' => 'card', 'title' => 'کارت ویزیت هوشمند NFC', 'price' => 328000, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 'stand', 'title' => 'استند رومیزی هوشمند', 'price' => 500000, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 'poster', 'title' => 'پوستر دیواری هوشمند', 'price' => 186000, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('store_products');
    }
};