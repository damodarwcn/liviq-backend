<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blogs', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->default(0)->after('is_published');
        });

        Schema::table('menus', function (Blueprint $table) {
            $table->string('menu_type', 30)->default('link')->after('location'); // link, mega_categories, mega_locations
            $table->json('mega_item_ids')->nullable()->after('menu_type');
        });
    }

    public function down(): void
    {
        Schema::table('menus', function (Blueprint $table) {
            $table->dropColumn(['menu_type', 'mega_item_ids']);
        });

        Schema::table('blogs', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
    }
};
