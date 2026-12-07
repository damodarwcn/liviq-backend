<?php

namespace App\Http\Controllers\Api\V1\Business;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessAppointment;
use App\Models\BusinessReview;
use App\Models\BusinessService as BusinessServiceModel;
use App\Models\BusinessStory;
use App\Services\BusinessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Business - Owner Dashboard
 */
class BusinessDashboardController extends Controller
{
    public function __construct(protected BusinessService $businessService) {}

    public function myBusinesses(Request $request): JsonResponse
    {
        $businesses = $this->businessService->getOwnerBusinesses($request->user());

        return response()->json(['data' => $businesses]);
    }

    public function storeBusiness(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'custom_category_name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email'],
            'website' => ['nullable', 'string', 'max:255'],
            'province_id' => ['nullable', 'integer'],
            'province_name' => ['nullable', 'string'],
            'district_id' => ['nullable', 'integer'],
            'district_name' => ['nullable', 'string'],
            'municipality_id' => ['nullable', 'integer'],
            'municipality_name' => ['nullable', 'string'],
            'ward' => ['nullable', 'string', 'max:20'],
            'street_address' => ['nullable', 'string'],
            'full_address' => ['nullable', 'string'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'logo' => ['nullable'],
        ]);

        $business = $this->businessService->createBusiness($request->user(), $validated);

        return response()->json([
            'message' => 'Business created successfully.',
            'data' => $business,
        ], 201);
    }

    public function completeProfile(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'owner_name' => ['nullable', 'string', 'max:255'],
            'owner_email' => ['nullable', 'email', 'max:255'],
            'owner_phone' => ['nullable', 'string', 'max:30'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'custom_category_name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email'],
            'website' => ['nullable', 'string', 'max:255'],
            'social_links' => ['nullable'],
            'province_id' => ['nullable', 'integer'],
            'province_name' => ['nullable', 'string'],
            'district_id' => ['nullable', 'integer'],
            'district_name' => ['nullable', 'string'],
            'municipality_id' => ['nullable', 'integer'],
            'municipality_name' => ['nullable', 'string'],
            'ward' => ['nullable', 'string', 'max:20'],
            'street_address' => ['nullable', 'string'],
            'full_address' => ['nullable', 'string'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'pan_vat_number' => ['nullable', 'string', 'max:80'],
            'registration_number' => ['nullable', 'string', 'max:80'],
            'logo' => ['nullable'],
            'cover_image' => ['nullable'],
            'pan_vat_photo' => ['nullable'],
            'citizenship_front' => ['nullable'],
            'citizenship_back' => ['nullable'],
            'national_id_card' => ['nullable'],
            'registration_certificate' => ['nullable'],
            'owner_photo' => ['nullable'],
            'signature' => ['nullable'],
            'remove_logo' => ['nullable'],
            'remove_cover_image' => ['nullable'],
            'remove_pan_vat_photo' => ['nullable'],
            'remove_citizenship_front' => ['nullable'],
            'remove_citizenship_back' => ['nullable'],
            'remove_national_id_card' => ['nullable'],
            'remove_registration_certificate' => ['nullable'],
            'remove_owner_photo' => ['nullable'],
            'remove_signature' => ['nullable'],
        ]);

        if (! empty($validated['owner_name']) || ! empty($validated['owner_email']) || ! empty($validated['owner_phone'])) {
            $request->user()->update(array_filter([
                'name' => $validated['owner_name'] ?? null,
                'email' => $validated['owner_email'] ?? null,
                'phone' => $validated['owner_phone'] ?? null,
            ]));
        }

        if (isset($validated['social_links']) && is_string($validated['social_links'])) {
            $validated['social_links'] = json_decode($validated['social_links'], true) ?: [];
        }

        $business = $this->businessService->completeProfileAndDocuments($request->user(), $id, $validated);

        return response()->json([
            'message' => 'Business profile and verification documents updated.',
            'data' => $business,
        ]);
    }

    public function toggleControls(Request $request, int $id): JsonResponse
    {
        $business = Business::where('user_id', $request->user()->id)->findOrFail($id);

        $validated = $request->validate([
            'reviews_enabled' => ['nullable', 'boolean'],
            'appointments_enabled' => ['nullable', 'boolean'],
        ]);

        $business->update($validated);

        return response()->json([
            'message' => 'Business settings updated.',
            'data' => $business->fresh(),
        ]);
    }

    public function addService(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price_type' => ['nullable', 'in:fixed,range,negotiable'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'price_max' => ['nullable', 'numeric', 'min:0'],
            'price_unit' => ['nullable', 'string', 'max:40'],
            'duration_minutes' => ['nullable', 'integer', 'min:1'],
            'image' => ['nullable', 'file', 'image', 'max:5120'],
            'metadata' => ['nullable'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'price.min' => 'Service price cannot be negative.',
            'price_max.min' => 'Maximum price cannot be negative.',
        ]);

        if (
            ($validated['price_type'] ?? 'fixed') === 'range' &&
            isset($validated['price'], $validated['price_max']) &&
            (float) $validated['price_max'] < (float) $validated['price']
        ) {
            return response()->json([
                'message' => 'Maximum price must be greater than or equal to minimum price.',
            ], 422);
        }

        if (isset($validated['metadata']) && is_string($validated['metadata'])) {
            $validated['metadata'] = json_decode($validated['metadata'], true) ?: [];
        }

        $service = $this->businessService->addService($request->user(), $id, $validated);

        return response()->json([
            'message' => 'Service added successfully.',
            'data' => $service,
        ], 201);
    }

    public function deleteService(Request $request, int $id, int $serviceId): JsonResponse
    {
        $business = Business::where('user_id', $request->user()->id)->findOrFail($id);
        $service = BusinessServiceModel::where('business_id', $business->id)->findOrFail($serviceId);
        $service->delete();

        return response()->json(['message' => 'Service deleted.']);
    }

    public function addStory(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/webm,video/quicktime', 'max:51200'],
            'video_url' => ['nullable', 'string', 'max:500'],
            'thumbnail' => ['nullable', 'image', 'max:5120'],
            'thumbnail_url' => ['nullable', 'string', 'max:500'],
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:180'],
        ]);

        $story = $this->businessService->addStory($request->user(), $id, $validated);

        return response()->json([
            'message' => 'Story uploaded.',
            'data' => $story,
        ], 201);
    }

    public function deleteStory(Request $request, int $id, int $storyId): JsonResponse
    {
        $business = Business::where('user_id', $request->user()->id)->findOrFail($id);
        BusinessStory::where('business_id', $business->id)->findOrFail($storyId)->delete();

        return response()->json(['message' => 'Story deleted.']);
    }

    public function reviews(Request $request): JsonResponse
    {
        $businessIds = $request->user()->businesses()->pluck('id');
        $reviews = BusinessReview::with(['user:id,name,avatar', 'business:id,name'])
            ->whereIn('business_id', $businessIds)
            ->when($request->integer('business_id'), fn ($q, $bId) => $q->where('business_id', $bId))
            ->latest()
            ->paginate(15);

        return response()->json($reviews);
    }

    public function replyReview(Request $request, int $reviewId): JsonResponse
    {
        $validated = $request->validate([
            'reply' => ['nullable', 'string', 'max:2000'],
            'is_visible' => ['nullable', 'boolean'],
        ]);

        $businessIds = $request->user()->businesses()->pluck('id');
        $review = BusinessReview::whereIn('business_id', $businessIds)->findOrFail($reviewId);

        $review->update([
            'reply' => $validated['reply'] ?? $review->reply,
            'replied_at' => isset($validated['reply']) ? now() : $review->replied_at,
            'is_visible' => $validated['is_visible'] ?? $review->is_visible,
        ]);

        return response()->json([
            'message' => 'Review updated.',
            'data' => $review->fresh(['user:id,name,avatar', 'business:id,name']),
        ]);
    }

    public function appointments(Request $request): JsonResponse
    {
        $businessIds = $request->user()->businesses()->pluck('id');
        $appointments = BusinessAppointment::with(['business:id,name', 'service:id,name,price'])
            ->whereIn('business_id', $businessIds)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()
            ->paginate(15);

        return response()->json($appointments);
    }

    public function updateAppointmentStatus(Request $request, int $appointmentId): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:pending,confirmed,completed,cancelled'],
        ]);

        $businessIds = $request->user()->businesses()->pluck('id');
        $appointment = BusinessAppointment::whereIn('business_id', $businessIds)->findOrFail($appointmentId);
        $appointment->update(['status' => $validated['status']]);

        return response()->json([
            'message' => 'Appointment status updated.',
            'data' => $appointment->fresh(['business:id,name', 'service:id,name']),
        ]);
    }

    public function getNotificationSettings(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->businessService->getNotificationSettings($request->user()),
        ]);
    }

    public function updateNotificationSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'notify_new_review' => ['sometimes', 'boolean'],
            'notify_new_appointment' => ['sometimes', 'boolean'],
            'notify_new_message' => ['sometimes', 'boolean'],
            'notify_new_report' => ['sometimes', 'boolean'],
            'notify_verification_updates' => ['sometimes', 'boolean'],
            'email_notifications' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'message' => 'Notification settings saved.',
            'data' => $this->businessService->updateNotificationSettings($request->user(), $validated),
        ]);
    }
}
