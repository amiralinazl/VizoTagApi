<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('physical_tags', function (Blueprint $table) {
            $table->string('title', 100)->nullable()->after('tag_code'); // عنوان تگ
        });
    }

    public function down(): void
    {
        Schema::table('physical_tags', function (Blueprint $table) {
            $table->dropColumn('title');
        });
    }
};