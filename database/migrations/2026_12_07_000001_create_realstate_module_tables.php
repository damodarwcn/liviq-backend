<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('realstate_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('account_type', 24); // agency, builder, developer
            $table->string('company_name');
            $table->string('slug')->unique();
            $table->string('email');
            $table->string('phone', 30);
            $table->string('website')->nullable();
            $table->longText('description')->nullable();
            $table->string('logo')->nullable();
            $table->string('cover_image')->nullable();

            // Owner details
            $table->string('owner_name')->nullable();
            $table->string('owner_phone', 30)->nullable();
            $table->string('owner_email')->nullable();
            $table->string('owner_citizenship_number', 80)->nullable();

            // Location
            $table->string('full_address', 500)->nullable();
            $table->unsignedInteger('province_id')->nullable();
            $table->string('province_name')->nullable();
            $table->unsignedInteger('district_id')->nullable();
            $table->string('district_name')->nullable();
            $table->unsignedInteger('municipality_id')->nullable();
            $table->string('municipality_name')->nullable();

            // Company Docs
            $table->string('registration_number', 80)->nullable();
            $table->string('pan_vat_number', 80)->nullable();
            $table->string('registration_certificate')->nullable();
            $table->string('pan_vat_photo')->nullable();
            $table->string('owner_id_photo')->nullable();
            $table->string('owner_photo')->nullable();

            // Verification
            $table->string('verification_status', 24)->default('pending'); // pending, ongoing, verified, rejected
            $table->text('verification_notes')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();

            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->timestamps();
        });

        Schema::create('realstate_agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained('realstate_accounts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('full_name');
            $table->string('email');
            $table->string('phone', 30);
            $table->string('avatar')->nullable();
            $table->string('designation', 100)->nullable();
            $table->string('license_number', 100)->nullable();
            $table->text('bio')->nullable();
            $table->unsignedInteger('total_sales')->default(0);
            $table->decimal('total_revenue', 14, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('realstate_property_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('icon')->nullable();
            $table->text('description')->nullable();
            $table->json('fields_schema')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('realstate_properties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->nullable()->constrained('realstate_accounts')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('property_type_id')->nullable()->constrained('realstate_property_types')->nullOnDelete();
            $table->string('property_type_name')->nullable();

            $table->string('title');
            $table->string('slug')->unique();
            $table->longText('description')->nullable();
            $table->string('purpose', 20)->default('sale'); // sale, rent, lease
            $table->string('listing_mode', 20)->default('single'); // single, multiple
            $table->string('location_mode', 20)->default('same'); // same, different
            $table->string('bulk_group_id', 64)->nullable()->index();
            $table->string('unit_label', 100)->nullable();

            // Price
            $table->string('price_type', 20)->default('fixed'); // fixed, range, negotiable
            $table->decimal('price', 14, 2)->nullable();
            $table->decimal('price_max', 14, 2)->nullable();
            $table->string('price_unit', 40)->default('NPR');

            // Location
            $table->string('full_address', 500)->nullable();
            $table->unsignedInteger('province_id')->nullable();
            $table->string('province_name')->nullable();
            $table->unsignedInteger('district_id')->nullable();
            $table->string('district_name')->nullable();
            $table->unsignedInteger('municipality_id')->nullable();
            $table->string('municipality_name')->nullable();
            $table->string('ward', 20)->nullable();
            $table->string('street_address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            // Multiple owners, dynamic fields, media
            $table->json('owners')->nullable();
            $table->json('dynamic_fields')->nullable();
            $table->json('images')->nullable();
            $table->json('site_plans')->nullable();
            $table->json('documents')->nullable();
            $table->string('video_url')->nullable();

            $table->string('status', 24)->default('available'); // available, under_offer, sold, rented
            $table->string('verification_status', 24)->default('verified');
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('views_count')->default(0);
            $table->timestamps();
        });

        Schema::create('realstate_property_agent', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('realstate_properties')->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('realstate_agents')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('realstate_favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('property_id')->constrained('realstate_properties')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'property_id']);
        });

        Schema::create('realstate_inquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->nullable()->constrained('realstate_properties')->nullOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('realstate_accounts')->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('realstate_agents')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 30);
            $table->text('message');
            $table->date('preferred_visit_date')->nullable();
            $table->string('status', 24)->default('new'); // new, contacted, visit_scheduled, closed_won, closed_lost
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('realstate_agency_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained('realstate_accounts')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->constrained('realstate_properties')->nullOnDelete();
            $table->text('message');
            $table->timestamps();
        });

        Schema::create('realstate_agent_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained('realstate_accounts')->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('realstate_agents')->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->constrained('realstate_properties')->nullOnDelete();
            $table->string('action', 64);
            $table->text('description');
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('realstate_agent_activities');
        Schema::dropIfExists('realstate_agency_messages');
        Schema::dropIfExists('realstate_inquiries');
        Schema::dropIfExists('realstate_favorites');
        Schema::dropIfExists('realstate_property_agent');
        Schema::dropIfExists('realstate_properties');
        Schema::dropIfExists('realstate_property_types');
        Schema::dropIfExists('realstate_agents');
        Schema::dropIfExists('realstate_accounts');
    }
};
