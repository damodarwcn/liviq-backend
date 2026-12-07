<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessAppointment;
use App\Models\BusinessClaim;
use App\Models\BusinessNotificationSetting;
use App\Models\BusinessReport;
use App\Models\BusinessReview;
use App\Models\BusinessService as BusinessServiceModel;
use App\Models\BusinessStory;
use App\Models\Category;
use App\Models\User;
use App\Repositories\Contracts\BusinessRepositoryInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BusinessService
{
    public function __construct(
        protected BusinessRepositoryInterface $businessRepo,
        protected NotificationService $notificationService,
    ) {}

    public function getOwnerBusinesses(User $owner)
    {
        return $this->businessRepo->getForOwner($owner->id)->map(function (Business $business) {
            $business->setAttribute('profile_completion', $business->getProfileCompletion());

            return $business;
        });
    }

    public function createBusiness(User $owner, array $data): Business
    {
        $existingBusinesses = $this->businessRepo->getForOwner($owner->id);

        // If the user already has a business, at least one must be verified before adding a new business
        if ($existingBusinesses->count() > 0 && ! $existingBusinesses->contains('verification_status', 'verified')) {
            throw ValidationException::withMessages([
                'business' => ['You must complete and verify your first business before adding another business.'],
            ]);
        }

        return DB::transaction(function () use ($owner, $data) {
            $categoryId = $data['category_id'] ?? null;
            $customCategoryName = $data['custom_category_name'] ?? null;

            if (! $categoryId && ! empty($customCategoryName)) {
                $category = Category::create([
                    'module' => 'business',
                    'name' => $customCategoryName,
                    'slug' => Str::slug($customCategoryName) . '-' . Str::lower(Str::random(4)),
                    'is_custom' => true,
                    'show_on_home' => false,
                    'is_active' => true,
                    'created_by' => $owner->id,
                ]);
                $categoryId = $category->id;
            }

            $logoPath = $this->storeFileIfUploaded($data['logo'] ?? null, 'businesses/logos');

            $business = $this->businessRepo->create([
                'user_id' => $owner->id,
                'category_id' => $categoryId,
                'custom_category_name' => $customCategoryName,
                'name' => $data['name'],
                'slug' => Str::slug($data['name']) . '-' . Str::lower(Str::random(5)),
                'description' => $data['description'] ?? null,
                'logo' => $logoPath ?? ($data['logo'] ?? null),
                'phone' => $data['phone'] ?? $owner->phone,
                'email' => $data['email'] ?? $owner->email,
                'website' => $data['website'] ?? null,
                'province_id' => $data['province_id'] ?? null,
                'province_name' => $data['province_name'] ?? null,
                'district_id' => $data['district_id'] ?? null,
                'district_name' => $data['district_name'] ?? null,
                'municipality_id' => $data['municipality_id'] ?? null,
                'municipality_name' => $data['municipality_name'] ?? null,
                'ward' => $data['ward'] ?? null,
                'street_address' => $data['street_address'] ?? null,
                'full_address' => $data['full_address'] ?? ($data['address'] ?? null),
                'postal_code' => $data['postal_code'] ?? null,
                'source' => 'manual',
                'is_claimed' => true,
                'verification_status' => 'pending',
            ]);

            $this->notificationService->notifySuperadmins(
                'business',
                'business_created',
                'New Business Added',
                "{$owner->name} added a new business: {$business->name}.",
                ['business_id' => $business->id]
            );

            return $business->fresh(['category']);
        });
    }

    public function completeProfileAndDocuments(User $owner, int $businessId, array $data): Business
    {
        /** @var Business $business */
        $business = $this->businessRepo->findOrFail($businessId);

        if ($business->user_id !== $owner->id) {
            abort(403, 'You do not own this business.');
        }

        $categoryId = $data['category_id'] ?? $business->category_id;
        $customCategoryName = $data['custom_category_name'] ?? $business->custom_category_name;

        if (! $categoryId && ! empty($customCategoryName)) {
            $category = Category::create([
                'module' => 'business',
                'name' => $customCategoryName,
                'slug' => Str::slug($customCategoryName) . '-' . Str::lower(Str::random(4)),
                'is_custom' => true,
                'show_on_home' => false,
                'is_active' => true,
                'created_by' => $owner->id,
            ]);
            $categoryId = $category->id;
        }

        $payload = [
            'name' => $data['name'] ?? $business->name,
            'category_id' => $categoryId,
            'custom_category_name' => $customCategoryName,
            'description' => $data['description'] ?? $business->description,
            'phone' => $data['phone'] ?? $business->phone,
            'email' => $data['email'] ?? $business->email,
            'website' => $data['website'] ?? $business->website,
            'social_links' => $data['social_links'] ?? $business->social_links,
            'province_id' => $data['province_id'] ?? $business->province_id,
            'province_name' => $data['province_name'] ?? $business->province_name,
            'district_id' => $data['district_id'] ?? $business->district_id,
            'district_name' => $data['district_name'] ?? $business->district_name,
            'municipality_id' => $data['municipality_id'] ?? $business->municipality_id,
            'municipality_name' => $data['municipality_name'] ?? $business->municipality_name,
            'ward' => $data['ward'] ?? $business->ward,
            'street_address' => $data['street_address'] ?? $business->street_address,
            'full_address' => $data['full_address'] ?? $business->full_address,
            'latitude' => $data['latitude'] ?? $business->latitude,
            'longitude' => $data['longitude'] ?? $business->longitude,
            'pan_vat_number' => $data['pan_vat_number'] ?? $business->pan_vat_number,
            'registration_number' => $data['registration_number'] ?? $business->registration_number,
        ];

        foreach (['logo', 'cover_image', 'pan_vat_photo', 'citizenship_front', 'citizenship_back', 'national_id_card', 'registration_certificate', 'owner_photo', 'signature'] as $fileField) {
            if (! empty($data["remove_{$fileField}"])) {
                $payload[$fileField] = null;
                continue;
            }
            $stored = $this->storeFileIfUploaded($data[$fileField] ?? null, "businesses/{$fileField}");
            if ($stored) {
                $payload[$fileField] = $stored;
            } elseif (isset($data[$fileField]) && is_string($data[$fileField])) {
                $payload[$fileField] = $data[$fileField];
            }
        }

        if ($business->verification_status === 'rejected') {
            $payload['verification_status'] = 'pending';
        }

        $updated = $this->businessRepo->update($business->id, $payload);

        $this->notificationService->notifySuperadmins(
            'business',
            'verification_documents_submitted',
            'Verification Documents Submitted',
            "{$owner->name} updated verification documents for {$updated->name}.",
            ['business_id' => $updated->id]
        );

        $updated->setAttribute('profile_completion', $updated->getProfileCompletion());

        return $updated;
    }

    public function addService(User $owner, int $businessId, array $data): BusinessServiceModel
    {
        /** @var Business $business */
        $business = $this->businessRepo->findOrFail($businessId);

        if ($business->user_id !== $owner->id) {
            abort(403, 'You do not own this business.');
        }

        if ($business->verification_status !== 'verified') {
            throw ValidationException::withMessages([
                'verification' => ['Your business must be verified before adding services.'],
            ]);
        }

        $imagePath = $this->storeFileIfUploaded($data['image'] ?? null, 'businesses/services');

        return $business->services()->create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']) . '-' . Str::lower(Str::random(4)),
            'description' => $data['description'] ?? null,
            'price_type' => $data['price_type'] ?? 'fixed',
            'price' => $data['price'] ?? null,
            'price_max' => ($data['price_type'] ?? 'fixed') === 'range' ? ($data['price_max'] ?? null) : null,
            'price_unit' => $data['price_unit'] ?? 'NPR',
            'duration_minutes' => $data['duration_minutes'] ?? null,
            'image' => $imagePath ?? (is_string($data['image'] ?? null) ? $data['image'] : null),
            'metadata' => is_array($data['metadata'] ?? null) ? array_filter($data['metadata'], fn ($v) => $v !== null && $v !== '') : null,
            'is_active' => $data['is_active'] ?? true,
            'sort_order' => $data['sort_order'] ?? ($business->services()->count() + 1),
        ]);
    }

    public function addStory(User $owner, int $businessId, array $data): BusinessStory
    {
        /** @var Business $business */
        $business = $this->businessRepo->findOrFail($businessId);

        if ($business->user_id !== $owner->id) {
            abort(403, 'You do not own this business.');
        }

        $videoPath = $this->storeFileIfUploaded($data['video'] ?? null, 'businesses/stories');
        $thumbPath = $this->storeFileIfUploaded($data['thumbnail'] ?? null, 'businesses/stories/thumbs');

        return $business->stories()->create([
            'user_id' => $owner->id,
            'title' => $data['title'] ?? null,
            'video_url' => $videoPath ?? ($data['video_url'] ?? ''),
            'thumbnail_url' => $thumbPath ?? ($data['thumbnail_url'] ?? null),
            'duration_seconds' => $data['duration_seconds'] ?? null,
            'is_active' => true,
            'expires_at' => now()->addHours(24),
        ]);
    }

    public function submitReview(int $businessId, User $user, array $data): BusinessReview
    {
        /** @var Business $business */
        $business = $this->businessRepo->findOrFail($businessId);

        if (! $business->reviews_enabled) {
            throw ValidationException::withMessages([
                'reviews' => ['Reviews are disabled for this business.'],
            ]);
        }

        $review = $business->reviews()->create([
            'user_id' => $user->id,
            'rating' => $data['rating'],
            'comment' => $data['comment'] ?? null,
            'is_visible' => true,
        ]);

        if ($business->owner) {
            $this->notificationService->notifyBusinessOwner(
                $business->owner,
                'notify_new_review',
                'new_review',
                'New Customer Review',
                "{$user->name} left a {$data['rating']}-star review on {$business->name}.",
                ['business_id' => $business->id, 'review_id' => $review->id]
            );
        }

        return $review->load('user:id,name,avatar');
    }

    public function bookAppointment(int $businessId, ?User $user, array $data): BusinessAppointment
    {
        /** @var Business $business */
        $business = $this->businessRepo->findOrFail($businessId);

        if (! $business->appointments_enabled) {
            throw ValidationException::withMessages([
                'appointments' => ['Appointments are currently disabled for this business.'],
            ]);
        }

        $appointment = $business->appointments()->create([
            'service_id' => $data['service_id'] ?? null,
            'user_id' => $user?->id,
            'customer_name' => $data['customer_name'],
            'customer_email' => $data['customer_email'] ?? null,
            'customer_phone' => $data['customer_phone'],
            'appointment_date' => $data['appointment_date'],
            'appointment_time' => $data['appointment_time'] ?? null,
            'notes' => $data['notes'] ?? null,
            'status' => 'pending',
        ]);

        if ($business->owner) {
            $this->notificationService->notifyBusinessOwner(
                $business->owner,
                'notify_new_appointment',
                'new_appointment',
                'New Appointment Request',
                "{$data['customer_name']} requested an appointment on {$data['appointment_date']}.",
                ['business_id' => $business->id, 'appointment_id' => $appointment->id]
            );
        }

        return $appointment->load('service:id,name,price');
    }

    public function reportBusiness(int $businessId, ?User $user, array $data): BusinessReport
    {
        /** @var Business $business */
        $business = $this->businessRepo->findOrFail($businessId);

        $report = $business->reports()->create([
            'user_id' => $user?->id,
            'reason' => $data['reason'],
            'description' => $data['description'] ?? null,
            'status' => 'pending',
        ]);

        if ($business->owner) {
            $this->notificationService->notifyBusinessOwner(
                $business->owner,
                'notify_new_report',
                'new_report',
                'Business Reported',
                "Your business {$business->name} received a report: {$data['reason']}.",
                ['business_id' => $business->id, 'report_id' => $report->id]
            );
        }

        $this->notificationService->notifySuperadmins(
            'business',
            'business_reported',
            'Business Report Submitted',
            "Business {$business->name} was reported for: {$data['reason']}.",
            ['business_id' => $business->id, 'report_id' => $report->id]
        );

        return $report;
    }

    public function claimBusiness(int $businessId, ?User $user, array $data): BusinessClaim
    {
        /** @var Business $business */
        $business = $this->businessRepo->findOrFail($businessId);

        if ($business->is_claimed && $business->user_id !== null) {
            throw ValidationException::withMessages([
                'business' => ['This business has already been claimed.'],
            ]);
        }

        if (! $user) {
            $email = $data['claimant_email'] ?? null;
            $phone = $data['claimant_phone'] ?? null;

            $user = User::query()
                ->when($email, fn ($q) => $q->where('email', $email))
                ->when(! $email && $phone, fn ($q) => $q->where('phone', $phone))
                ->first();

            if (! $user && $phone) {
                $user = User::where('phone', $phone)->first();
            }

            if (! $user) {
                $user = User::create([
                    'name' => $data['claimant_name'],
                    'email' => $data['claimant_email'],
                    'phone' => $data['claimant_phone'],
                    'password' => $data['password'] ?? Str::random(16),
                    'role' => 'business',
                    'is_active' => true,
                ]);
            }
        }

        $alreadyPending = BusinessClaim::where('business_id', $business->id)
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->exists();

        if ($alreadyPending) {
            throw ValidationException::withMessages([
                'business' => ['You already have a pending claim request for this business.'],
            ]);
        }

        $proofPath = $this->storeFileIfUploaded($data['proof_document'] ?? null, 'businesses/claims');

        $claim = BusinessClaim::create([
            'business_id' => $business->id,
            'user_id' => $user->id,
            'claimant_name' => $data['claimant_name'] ?? $user->name,
            'claimant_email' => $data['claimant_email'] ?? $user->email,
            'claimant_phone' => $data['claimant_phone'] ?? $user->phone,
            'business_role' => $data['business_role'] ?? 'Owner',
            'pan_vat_number' => $data['pan_vat_number'] ?? null,
            'registration_number' => $data['registration_number'] ?? null,
            'status' => 'pending',
            'proof_document' => $proofPath ?? ($data['proof_document'] ?? null),
            'notes' => $data['notes'] ?? null,
        ]);

        $this->notificationService->notifySuperadmins(
            'business',
            'claim_submitted',
            'New Business Claim Request',
            "{$claim->claimant_name} requested to claim {$business->name}.",
            [
                'business_id' => $business->id,
                'business_name' => $business->name,
                'user_name' => $claim->claimant_name,
                'claim_id' => $claim->id,
            ]
        );

        return $claim;
    }

    /**
     * Search & optionally import businesses from Google Places API (or return local unclaimed ones).
     */
    public function searchPlaces(string $query, ?string $location = null): array
    {
        $apiKey = config('services.google_places.key');

        if (! $apiKey) {
            return Business::query()
                ->where('source', 'places_api')
                ->where('name', 'like', "%{$query}%")
                ->limit(15)
                ->get()
                ->toArray();
        }

        $client = (app()->isLocal() ? Http::withoutVerifying() : Http::timeout(10))
            ->withHeaders([
                'X-Goog-Api-Key' => $apiKey,
                'X-Goog-FieldMask' => 'places.id,places.displayName,places.formattedAddress,places.location',
            ]);

        $response = $client->post('https://places.googleapis.com/v1/places:searchText', [
            'textQuery' => trim($query . ' ' . ($location ?? 'Nepal')),
            'pageSize' => 15,
        ]);

        if (! $response->ok()) {
            return [];
        }

        $results = $response->json('places', []);
        $synced = [];

        foreach (array_slice($results, 0, 15) as $place) {
            $placeId = $place['id'] ?? null;
            if (! $placeId) {
                continue;
            }

            $name = $place['displayName']['text'] ?? 'Unnamed Place';
            $business = Business::firstOrCreate(
                ['place_id' => $placeId],
                [
                    'name' => $name,
                    'slug' => Str::slug($name) . '-' . Str::lower(Str::random(5)),
                    'full_address' => $place['formattedAddress'] ?? null,
                    'latitude' => $place['location']['latitude'] ?? null,
                    'longitude' => $place['location']['longitude'] ?? null,
                    'source' => 'places_api',
                    'is_claimed' => false,
                    'verification_status' => 'pending',
                    'is_active' => true,
                ]
            );

            $synced[] = $business;
        }

        return $synced;
    }

    public function getNotificationSettings(User $user): BusinessNotificationSetting
    {
        return BusinessNotificationSetting::firstOrCreate(['user_id' => $user->id]);
    }

    public function updateNotificationSettings(User $user, array $data): BusinessNotificationSetting
    {
        $settings = $this->getNotificationSettings($user);
        $settings->update($data);

        return $settings->fresh();
    }

    protected function storeFileIfUploaded(mixed $file, string $directory): ?string
    {
        if ($file instanceof UploadedFile) {
            $path = $file->store($directory, 'public');

            return '/storage/' . $path;
        }

        return null;
    }
}
