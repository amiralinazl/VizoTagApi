<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            if (!Schema::hasColumn('businesses', 'latitude')) {
                $table->string('latitude', 30)->nullable()->after('address');
            }
            if (!Schema::hasColumn('businesses', 'longitude')) {
                $table->string('longitude', 30)->nullable()->after('latitude');
            }
            if (!Schema::hasColumn('businesses', 'neshan_url')) {
                $table->string('neshan_url', 500)->nullable()->after('longitude');
            }
            if (!Schema::hasColumn('businesses', 'balad_url')) {
                $table->string('balad_url', 500)->nullable()->after('neshan_url');
            }
        });

        // اطمینان از وجود ستون category در جدول محصولات
        if (Schema::hasTable('products') && !Schema::hasColumn('products', 'category')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('category', 190)->nullable()->after('name');
            });
        }
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $columns = ['latitude', 'longitude', 'neshan_url', 'balad_url'];
            foreach ($columns as $col) {
                if (Schema::hasColumn('businesses', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};