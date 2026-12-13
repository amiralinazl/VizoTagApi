<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('display_name')->nullable()->after('name');
            $table->text('description')->nullable()->after('display_name');
            $table->string('logo')->nullable()->after('description');
            $table->string('phone')->nullable()->after('logo');
            $table->string('whatsapp')->nullable()->after('phone');
            $table->text('address')->nullable()->after('whatsapp');
            $table->string('instagram')->nullable()->after('address');
            $table->string('telegram')->nullable()->after('instagram');
            $table->string('website')->nullable()->after('telegram');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn([
                'display_name',
                'description',
                'logo',
                'phone',
                'whatsapp',
                'address',
                'instagram',
                'telegram',
                'website',
            ]);
        });
    }
};