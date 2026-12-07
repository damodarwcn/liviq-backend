<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_services', function (Blueprint $table) {
            if (! Schema::hasColumn('business_services', 'price_type')) {
                $table->string('price_type', 20)->default('fixed')->after('description');
                $table->decimal('price_max', 12, 2)->nullable()->after('price');
                $table->json('metadata')->nullable()->after('image');
            }
        });
    }

    public function down(): void
    {
        Schema::table('business_services', function (Blueprint $table) {
            foreach (['price_type', 'price_max', 'metadata'] as $col) {
                if (Schema::hasColumn('business_services', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
