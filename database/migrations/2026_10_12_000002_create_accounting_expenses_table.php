<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('expenses')) {
            Schema::create('expenses', function (Blueprint $table) {
                $table->id();
                $table->string('title', 200);
                $table->enum('category', [
                    'raw_materials',
                    'print_service',
                    'shipping',
                    'server_it',
                    'marketing',
                    'salary',
                    'other'
                ])->default('raw_materials');
                $table->decimal('amount', 15, 2);
                $table->text('description')->nullable();
                $table->date('spent_at');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};