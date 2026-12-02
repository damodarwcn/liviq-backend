<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('national_id_card')->nullable()->after('citizenship_back');
            $table->string('registration_certificate')->nullable()->after('national_id_card');
            $table->string('signature')->nullable()->after('owner_photo');
            $table->json('social_links')->nullable()->after('website');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn([
                'national_id_card',
                'registration_certificate',
                'signature',
                'social_links',
            ]);
        });
    }
};
