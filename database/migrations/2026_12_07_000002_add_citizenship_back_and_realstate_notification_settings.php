<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('realstate_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('realstate_accounts', 'owner_citizenship_front')) {
                $table->string('owner_citizenship_front')->nullable()->after('owner_id_photo');
                $table->string('owner_citizenship_back')->nullable()->after('owner_citizenship_front');
            }
        });

        Schema::create('realstate_notification_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->boolean('notify_new_inquiry')->default(true);
            $table->boolean('notify_visit_scheduled')->default(true);
            $table->boolean('notify_property_favorited')->default(false);
            $table->boolean('notify_verification_updates')->default(true);
            $table->boolean('email_notifications')->default(true);
            $table->boolean('sms_notifications')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('realstate_notification_settings');

        Schema::table('realstate_accounts', function (Blueprint $table) {
            foreach (['owner_citizenship_front', 'owner_citizenship_back'] as $col) {
                if (Schema::hasColumn('realstate_accounts', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
