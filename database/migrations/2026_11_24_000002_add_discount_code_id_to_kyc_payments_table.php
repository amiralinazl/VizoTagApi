<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('kyc_payments', function (Blueprint $table) {
            if (!Schema::hasColumn('kyc_payments', 'discount_code_id')) {
                $table->foreignId('discount_code_id')
                    ->nullable()
                    ->after('user_id')
                    ->constrained('discount_codes')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('kyc_payments', function (Blueprint $table) {
            if (Schema::hasColumn('kyc_payments', 'discount_code_id')) {
                $table->dropConstrainedForeignId('discount_code_id');
            }
        });
    }
};