<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiviqApiV1Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_nepali_address_suggestions_endpoint_returns_matches(): void
    {
        $response = $this->getJson('/api/v1/shared/addresses/suggest?q=Kathmandu');

        $response->assertOk()
            ->assertJsonStructure(['data' => [['province_name', 'district_name', 'municipality_name', 'full_address']]]);
    }

    public function test_business_registration_verification_and_service_creation_flow(): void
    {
        // 1. Register business owner
        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'Test Owner',
            'email' => 'testowner@liviq.test',
            'phone' => '9811112222',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'business',
            'business_name' => 'Test Everest Cafe',
            'full_address' => 'Kathmandu Metropolitan City, Bagmati Province',
        ]);

        $register->assertCreated();
        $token = $register->json('data.token');
        $businessId = $register->json('data.business.id');
        $emailOtp = $register->json('data.verification.dev_email_otp');
        $phoneOtp = $register->json('data.verification.dev_phone_otp');

        // 2. Verify email & phone
        $this->withToken($token)->postJson('/api/v1/auth/verify-email', ['otp' => $emailOtp])->assertOk();
        $this->withToken($token)->postJson('/api/v1/auth/verify-phone', ['otp' => $phoneOtp])->assertOk();

        // 3. Cannot add service before business is verified
        $this->withToken($token)
            ->postJson("/api/v1/business/dashboard/businesses/{$businessId}/services", [
                'name' => 'Blocked Service',
                'price' => 500,
            ])
            ->assertStatus(422);

        // 4. Superadmin transitions pending -> ongoing -> verified
        $admin = User::where('role', 'superadmin')->firstOrFail();

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/superadmin/businesses/{$businessId}/verification", [
                'verification_status' => 'ongoing',
            ])
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/superadmin/businesses/{$businessId}/verification", [
                'verification_status' => 'verified',
            ])
            ->assertOk();

        // 5. Now verified business can add service
        $owner = User::where('email', 'testowner@liviq.test')->firstOrFail();
        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v1/business/dashboard/businesses/{$businessId}/services", [
                'name' => 'Latte Art Workshop',
                'price' => 1200,
            ])
            ->assertCreated();
    }

    public function test_public_review_appointment_and_report_endpoints(): void
    {
        $business = Business::where('verification_status', 'verified')->firstOrFail();
        $user = User::where('role', 'user')->firstOrFail();

        $this->postJson("/api/v1/businesses/{$business->id}/appointments", [
            'customer_name' => 'Sita Rai',
            'customer_phone' => '9841000000',
            'appointment_date' => now()->addDays(2)->toDateString(),
        ])->assertCreated();

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/businesses/{$business->id}/reviews", [
                'rating' => 5,
                'comment' => 'Great coffee and service!',
            ])
            ->assertCreated();

        $this->postJson("/api/v1/businesses/{$business->id}/report", [
            'reason' => 'Test Report',
            'description' => 'Automated test report',
        ])->assertCreated();
    }

    public function test_superadmin_module_isolation_and_category_reorder(): void
    {
        $admin = User::where('role', 'superadmin')->firstOrFail();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/superadmin/dashboard?module=realstate')
            ->assertOk()
            ->assertJsonPath('data.module', 'realstate')
            ->assertJsonMissingPath('data.total_businesses');

        $ids = Category::where('module', 'business')->orderBy('sort_order')->pluck('id')->reverse()->values()->all();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/superadmin/categories/reorder', [
                'module' => 'business',
                'ids' => $ids,
            ])
            ->assertOk();
    }
}
