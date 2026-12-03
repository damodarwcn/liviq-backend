<?php

namespace App\Http\Controllers\Api\V1\Business;

use App\Http\Controllers\Controller;
use App\Models\BusinessReview;
use App\Repositories\Contracts\BusinessRepositoryInterface;
use App\Services\BusinessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Business - Public
 */
class PublicBusinessController extends Controller
{
    public function __construct(
        protected BusinessRepositoryInterface $businessRepo,
        protected BusinessService $businessService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->only([
            'search',
            'category_id',
            'district_id',
            'municipality_id',
            'verified_only',
            'is_claimed',
        ]);

        $perPage = min(max($request->integer('per_page', 12), 1), 50);

        return response()->json($this->businessRepo->paginatePublic($filters, $perPage));
    }

    public function show(string $slug): JsonResponse
    {
        $business = $this->businessRepo->findBySlug($slug);
        if (! $business) {
            abort(404, 'Business not found.');
        }

        $reviews = $business->reviews_enabled
            ? BusinessReview::with('user:id,name,avatar')
                ->where('business_id', $business->id)
                ->where('is_visible', true)
                ->latest()
                ->paginate(10)
            : null;

        return response()->json([
            'data' => [
                'business' => $business,
                'reviews' => $reviews,
            ],
        ]);
    }

    public function searchPlaces(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2'],
            'location' => ['nullable', 'string'],
        ]);

        $places = $this->businessService->searchPlaces($validated['q'], $validated['location'] ?? null);

        return response()->json(['data' => $places]);
    }

    public function submitReview(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $review = $this->businessService->submitReview($id, $request->user(), $validated);

        return response()->json([
            'message' => 'Review submitted successfully.',
            'data' => $review,
        ], 201);
    }

    public function bookAppointment(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'service_id' => ['nullable', 'integer', 'exists:business_services,id'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:30'],
            'appointment_date' => ['required', 'date', 'after_or_equal:today'],
            'appointment_time' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $appointment = $this->businessService->bookAppointment($id, $request->user(), $validated);

        return response()->json([
            'message' => 'Appointment booked successfully.',
            'data' => $appointment,
        ], 201);
    }

    public function report(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $report = $this->businessService->reportBusiness($id, $request->user(), $validated);

        return response()->json([
            'message' => 'Report submitted. Our team will review it shortly.',
            'data' => $report,
        ], 201);
    }

    public function claim(Request $request, int $id): JsonResponse
    {
        $user = auth('sanctum')->user();

        $validated = $request->validate([
            'claimant_name' => [$user ? 'nullable' : 'required', 'string', 'max:255'],
            'claimant_email' => [$user ? 'nullable' : 'required', 'email', 'max:255'],
            'claimant_phone' => [$user ? 'nullable' : 'required', 'string', 'max:30'],
            'business_role' => ['required', 'string', 'max:100'],
            'pan_vat_number' => ['nullable', 'string', 'max:80'],
            'registration_number' => ['nullable', 'string', 'max:80'],
            'password' => ['nullable', 'string', 'min:8'],
            'notes' => ['required', 'string', 'max:2000'],
            'proof_document' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        $claim = $this->businessService->claimBusiness($id, $user, $validated);

        return response()->json([
            'message' => 'Claim request submitted for review. Once approved by Superadmin, this business will appear in your dashboard.',
            'data' => $claim,
        ], 201);
    }
}
