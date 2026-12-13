<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            if (!Schema::hasColumn('businesses', 'headline')) {
                $table->string('headline')->nullable()->after('display_name');
            }
            if (!Schema::hasColumn('businesses', 'cover')) {
                $table->string('cover')->nullable()->after('logo');
            }
            if (!Schema::hasColumn('businesses', 'email')) {
                $table->string('email')->nullable()->after('phone');
            }
            if (!Schema::hasColumn('businesses', 'linkedin')) {
                $table->string('linkedin')->nullable()->after('instagram');
            }
            if (!Schema::hasColumn('businesses', 'is_public')) {
                $table->boolean('is_public')->default(true)->after('theme');
            }
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['headline', 'cover', 'email', 'linkedin', 'is_public']);
        });
    }
};