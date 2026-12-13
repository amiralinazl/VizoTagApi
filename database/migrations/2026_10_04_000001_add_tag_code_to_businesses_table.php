<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('tag_code', 10)->nullable()->unique()->after('slug')->index();
        });

        // مقداردهی اولیه برای کسب‌وکارهایی که از قبل در دیتابیس ثبت شده‌اند
        $businesses = DB::table('businesses')->whereNull('tag_code')->get();
        foreach ($businesses as $biz) {
            do {
                $code = Str::random(7);
            } while (DB::table('businesses')->where('tag_code', $code)->exists());

            DB::table('businesses')->where('id', $biz->id)->update(['tag_code' => $code]);
        }
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('tag_code');
        });
    }
};