<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('discount_codes', function (Blueprint $table) {
            if (!Schema::hasColumn('discount_codes', 'percent')) {
                $table->unsignedTinyInteger('percent')->nullable()->after('title')->comment('درصد تخفیف بین 1 تا 100');
            }
        });
    }

    public function down(): void
    {
        Schema::table('discount_codes', function (Blueprint $table) {
            if (Schema::hasColumn('discount_codes', 'percent')) {
                $table->dropColumn('percent');
            }
        });
    }
};