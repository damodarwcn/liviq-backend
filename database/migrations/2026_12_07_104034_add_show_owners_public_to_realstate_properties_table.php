<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('realstate_properties', function (Blueprint $table) {
            $table->boolean('show_owners_public')->default(false)->after('owners');
        });
    }

    public function down(): void
    {
        Schema::table('realstate_properties', function (Blueprint $table) {
            $table->dropColumn('show_owners_public');
        });
    }
};
