<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::create('notification_rules', function (Blueprint $table) {
            $table->id();
            $table->string('module', 32)->default('business');
            $table->string('section', 64);
            $table->string('action_key', 80);
            $table->string('action_label', 150);
            $table->string('description', 500)->nullable();
            $table->string('recipient_type', 32)->default('superadmin'); // superadmin, business_owner, user, both
            $table->boolean('enable_internal')->default(true);
            $table->boolean('enable_email')->default(false);
            $table->boolean('enable_sms')->default(false);
            $table->string('internal_title_template', 255)->nullable();
            $table->text('internal_body_template')->nullable();
            $table->string('email_subject_template', 255)->nullable();
            $table->text('email_body_template')->nullable();
            $table->text('sms_body_template')->nullable();
            $table->json('available_variables')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['module', 'action_key']);
        });

        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->string('module', 32)->default('business');
            $table->string('action_key', 80);
            $table->string('channel', 24); // internal, email, sms
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_address', 255)->nullable();
            $table->string('subject', 255)->nullable();
            $table->text('body');
            $table->string('status', 24)->default('sent'); // sent, failed, skipped
            $table->text('error_message')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['module', 'channel', 'status']);
            $table->index(['module', 'created_at']);
        });

        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->string('module', 32)->default('business');
            $table->string('session_id', 100)->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->string('path', 255)->index();
            $table->string('page_title', 255)->nullable();
            $table->string('referrer', 500)->nullable();
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 100)->nullable();
            $table->string('device_type', 32)->nullable();
            $table->string('browser', 64)->nullable();
            $table->string('os', 64)->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->timestamps();

            $table->index(['module', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visits');
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('notification_rules');

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};
