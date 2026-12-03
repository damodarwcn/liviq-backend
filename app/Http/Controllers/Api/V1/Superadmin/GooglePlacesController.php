<?php

namespace App\Http\Controllers\Api\V1\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * @tags Superadmin Google Places Import (Places API New)
 */
class GooglePlacesController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'location' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'radius' => ['nullable', 'integer', 'min:500', 'max:50000'],
            'page_token' => ['nullable', 'string'],
        ]);

        $apiKey = config('services.google_places.key');
        if (! $apiKey) {
            return response()->json([
                'message' => 'GOOGLE_PLACES_API_KEY is not configured in backend .env.',
            ], 422);
        }

        $location = trim((string) ($validated['location'] ?? ''));
        $categoryKeyword = trim((string) ($validated['category'] ?? ''));
        if (! $categoryKeyword && ! empty($validated['category_id'])) {
            $cat = Category::find($validated['category_id']);
            $categoryKeyword = $cat?->name ?? '';
        }

        if (! $location && ! $categoryKeyword && empty($validated['page_token'])) {
            return response()->json([
                'message' => 'Please provide a location or business category to search.',
            ], 422);
        }

        $radius = (float) ($validated['radius'] ?? 5000);
        $textQuery = trim(($categoryKeyword ?: 'business') . ' in ' . ($location ?: 'Nepal'));

        $body = [
            'textQuery' => $textQuery,
            'pageSize' => 20,
        ];

        if (! empty($validated['page_token'])) {
            $body['pageToken'] = $validated['page_token'];
        } elseif ($location !== '') {
            $coords = $this->resolveCoordinates($location, $apiKey);
            if ($coords) {
                $body['locationBias'] = [
                    'circle' => [
                        'center' => [
                            'latitude' => $coords['lat'],
                            'longitude' => $coords['lng'],
                        ],
                        'radius' => $radius,
                    ],
                ];
            }
        }

        $response = $this->httpClient(15)
            ->withHeaders([
                'X-Goog-Api-Key' => $apiKey,
                'X-Goog-FieldMask' => implode(',', [
                    'places.id',
                    'places.displayName',
                    'places.formattedAddress',
                    'places.location',
                    'places.nationalPhoneNumber',
                    'places.internationalPhoneNumber',
                    'places.websiteUri',
                    'places.rating',
                    'places.userRatingCount',
                    'places.types',
                    'places.businessStatus',
                    'places.editorialSummary',
                    'places.photos',
                    'nextPageToken',
                ]),
            ])
            ->post('https://places.googleapis.com/v1/places:searchText', $body);

        $payload = $response->json();

        if (! $response->ok()) {
            $errorMsg = $payload['error']['message'] ?? 'Failed to reach Google Places API (New).';

            return response()->json(['message' => $errorMsg], 422);
        }

        $results = $payload['places'] ?? [];
        $existingPlaceIds = Business::whereNotNull('place_id')
            ->pluck('place_id')
            ->flip();

        $fresh = [];
        $skippedExisting = 0;

        foreach ($results as $place) {
            $placeId = $place['id'] ?? null;
            if (! $placeId) {
                continue;
            }
            if ($existingPlaceIds->has($placeId)) {
                $skippedExisting++;
                continue;
            }

            $fresh[] = [
                'place_id' => $placeId,
                'name' => $place['displayName']['text'] ?? 'Unnamed Business',
                'full_address' => $place['formattedAddress'] ?? null,
                'latitude' => $place['location']['latitude'] ?? null,
                'longitude' => $place['location']['longitude'] ?? null,
                'phone' => $place['nationalPhoneNumber'] ?? $place['internationalPhoneNumber'] ?? null,
                'website' => $place['websiteUri'] ?? null,
                'description' => $place['editorialSummary']['text'] ?? null,
                'rating' => $place['rating'] ?? null,
                'user_ratings_total' => $place['userRatingCount'] ?? 0,
                'types' => $place['types'] ?? [],
                'business_status' => $place['businessStatus'] ?? 'OPERATIONAL',
                'photo_name' => $place['photos'][0]['name'] ?? null,
            ];
        }

        return response()->json([
            'data' => $fresh,
            'next_page_token' => $payload['nextPageToken'] ?? null,
            'skipped_existing_count' => $skippedExisting,
            'total_from_api' => count($results),
        ]);
    }

    public function import(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'places' => ['required', 'array', 'min:1'],
            'places.*.place_id' => ['required', 'string', 'max:255'],
            'places.*.name' => ['required', 'string', 'max:255'],
            'places.*.full_address' => ['nullable', 'string', 'max:500'],
            'places.*.latitude' => ['nullable', 'numeric'],
            'places.*.longitude' => ['nullable', 'numeric'],
            'places.*.phone' => ['nullable', 'string', 'max:50'],
            'places.*.website' => ['nullable', 'string', 'max:500'],
            'places.*.description' => ['nullable', 'string'],
            'places.*.photo_name' => ['nullable', 'string', 'max:500'],
            'places.*.types' => ['nullable', 'array'],
        ]);

        $apiKey = config('services.google_places.key');
        $imported = [];
        $skipped = 0;

        foreach ($validated['places'] as $place) {
            if (Business::where('place_id', $place['place_id'])->exists()) {
                $skipped++;
                continue;
            }

            $coverImage = null;
            if (! empty($place['photo_name']) && $apiKey) {
                $coverImage = "https://places.googleapis.com/v1/{$place['photo_name']}/media?maxWidthPx=1200&key={$apiKey}";
            }

            $business = Business::create([
                'user_id' => null,
                'category_id' => $validated['category_id'] ?? null,
                'custom_category_name' => empty($validated['category_id']) && ! empty($place['types'][0])
                    ? Str::headline(str_replace('_', ' ', $place['types'][0]))
                    : null,
                'name' => $place['name'],
                'slug' => Str::slug($place['name']) . '-' . Str::lower(Str::random(5)),
                'description' => $place['description'] ?? null,
                'phone' => $place['phone'] ?? null,
                'website' => $place['website'] ?? null,
                'full_address' => $place['full_address'] ?? null,
                'latitude' => $place['latitude'] ?? null,
                'longitude' => $place['longitude'] ?? null,
                'cover_image' => $coverImage,
                'place_id' => $place['place_id'],
                'source' => 'places_api',
                'is_claimed' => false,
                'verification_status' => 'pending',
                'is_active' => true,
            ]);

            $imported[] = $business;
        }

        return response()->json([
            'message' => count($imported) . ' business(es) imported successfully.',
            'imported_count' => count($imported),
            'skipped_count' => $skipped,
            'data' => $imported,
        ], 201);
    }

    protected function resolveCoordinates(string $location, string $apiKey): ?array
    {
        $knownCities = [
            'kathmandu' => ['lat' => 27.7172, 'lng' => 85.3240],
            'lalitpur' => ['lat' => 27.6588, 'lng' => 85.3247],
            'patan' => ['lat' => 27.6644, 'lng' => 85.3188],
            'bhaktapur' => ['lat' => 27.6710, 'lng' => 85.4298],
            'pokhara' => ['lat' => 28.2096, 'lng' => 83.9856],
            'biratnagar' => ['lat' => 26.4525, 'lng' => 87.2718],
            'birgunj' => ['lat' => 27.0104, 'lng' => 84.8774],
            'butwal' => ['lat' => 27.7006, 'lng' => 83.4484],
            'dharan' => ['lat' => 26.8065, 'lng' => 87.2846],
            'bharatpur' => ['lat' => 27.6833, 'lng' => 84.4333],
            'chitwan' => ['lat' => 27.5291, 'lng' => 84.3542],
            'hetauda' => ['lat' => 27.4287, 'lng' => 85.0322],
            'nepalgunj' => ['lat' => 28.0500, 'lng' => 81.6167],
            'itahari' => ['lat' => 26.6646, 'lng' => 87.2718],
            'janakpur' => ['lat' => 26.7271, 'lng' => 85.9407],
            'dhangadhi' => ['lat' => 28.7014, 'lng' => 80.5897],
        ];

        $lower = strtolower($location);
        foreach ($knownCities as $city => $coords) {
            if (str_contains($lower, $city)) {
                return $coords;
            }
        }

        // Optional fallback to Geocoding API if enabled
        try {
            $res = $this->httpClient(5)->get('https://maps.googleapis.com/maps/api/geocode/json', [
                'address' => str_contains($lower, 'nepal') ? $location : "{$location}, Nepal",
                'key' => $apiKey,
            ]);
            if ($res->ok() && ! empty($res->json('results.0.geometry.location'))) {
                return $res->json('results.0.geometry.location');
            }
        } catch (\Throwable) {
            // rely on textQuery
        }

        return null;
    }

    protected function httpClient(int $timeoutSeconds = 10)
    {
        $client = Http::timeout($timeoutSeconds);

        return app()->isLocal() ? $client->withoutVerifying() : $client;
    }
}
