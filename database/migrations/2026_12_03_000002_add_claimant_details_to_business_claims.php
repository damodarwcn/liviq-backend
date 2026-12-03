<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_claims', function (Blueprint $table) {
            if (! Schema::hasColumn('business_claims', 'claimant_name')) {
                $table->string('claimant_name')->nullable()->after('user_id');
                $table->string('claimant_email')->nullable()->after('claimant_name');
                $table->string('claimant_phone', 30)->nullable()->after('claimant_email');
                $table->string('business_role', 100)->nullable()->after('claimant_phone');
                $table->string('pan_vat_number', 80)->nullable()->after('business_role');
                $table->string('registration_number', 80)->nullable()->after('pan_vat_number');
            }
        });
    }

    public function down(): void
    {
        Schema::table('business_claims', function (Blueprint $table) {
            foreach (['claimant_name', 'claimant_email', 'claimant_phone', 'business_role', 'pan_vat_number', 'registration_number'] as $col) {
                if (Schema::hasColumn('business_claims', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
