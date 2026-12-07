<?php

namespace App\Http\Controllers\Api\V1\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\RealstateAccount;
use App\Models\RealstateProperty;
use App\Models\RealstatePropertyType;
use App\Services\NotificationService;
use App\Services\RealstateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * @tags Superadmin - Realstate Module
 */
class RealstateSuperadminController extends Controller
{
    public function __construct(
        protected RealstateService $realstateService,
        protected NotificationService $notificationService,
    ) {}

    public function accounts(Request $request): JsonResponse
    {
        $accounts = RealstateAccount::with('user:id,name,email,phone')
            ->withCount(['properties', 'agents'])
            ->when($request->query('account_type'), fn ($q, $t) => $q->where('account_type', $t))
            ->when($request->query('verification_status'), fn ($q, $s) => $q->where('verification_status', $s))
            ->when($request->query('search'), function ($q, $s) {
                $q->where(fn ($sub) => $sub
                    ->where('company_name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('owner_name', 'like', "%{$s}%"));
            })
            ->latest()
            ->paginate(20);

        return response()->json($accounts);
    }

    public function updateAccountVerification(Request $request, int $id): JsonResponse
    {
        $account = RealstateAccount::findOrFail($id);
        $validated = $request->validate([
            'verification_status' => ['required', 'in:pending,ongoing,verified,rejected'],
            'verification_notes' => ['nullable', 'string'],
        ]);

        $account->update([
            'verification_status' => $validated['verification_status'],
            'verification_notes' => $validated['verification_notes'] ?? null,
            'verified_at' => $validated['verification_status'] === 'verified' ? now() : null,
            'verified_by' => $validated['verification_status'] === 'verified' ? $request->user()->id : null,
        ]);

        if ($account->user_id) {
            $this->notificationService->notifyUser(
                $account->user_id,
                'realstate',
                'realstate_verification_updated',
                'Account Verification Updated',
                "Your {$account->account_type} account ({$account->company_name}) status is now: " . strtoupper($validated['verification_status']),
                ['account_id' => $account->id]
            );
        }

        return response()->json(['message' => 'Verification status updated.', 'data' => $account->fresh()]);
    }

    public function propertyTypes(): JsonResponse
    {
        $this->realstateService->ensureDefaultPropertyTypes();

        return response()->json([
            'data' => RealstatePropertyType::orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function storePropertyType(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string'],
            'fields_schema' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $type = RealstatePropertyType::create([
            'name' => $validated['name'],
            'slug' => Str::slug($validated['name']) . '-' . Str::lower(Str::random(4)),
            'icon' => $validated['icon'] ?? 'Building2',
            'description' => $validated['description'] ?? null,
            'fields_schema' => $validated['fields_schema'] ?? [],
            'is_active' => $validated['is_active'] ?? true,
            'sort_order' => RealstatePropertyType::count() + 1,
        ]);

        return response()->json(['message' => 'Property type created.', 'data' => $type], 201);
    }

    public function updatePropertyType(Request $request, int $id): JsonResponse
    {
        $type = RealstatePropertyType::findOrFail($id);
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string'],
            'fields_schema' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $type->update($validated);

        return response()->json(['message' => 'Property type updated.', 'data' => $type->fresh()]);
    }

    public function deletePropertyType(int $id): JsonResponse
    {
        RealstatePropertyType::findOrFail($id)->delete();

        return response()->json(['message' => 'Property type deleted.']);
    }

    public function properties(Request $request): JsonResponse
    {
        $props = RealstateProperty::with([
            'account:id,company_name,account_type,verification_status',
            'propertyType:id,name',
            'agents:id,full_name',
        ])
            ->when($request->query('account_id'), fn ($q, $id) => $q->where('account_id', $id))
            ->when($request->query('search'), fn ($q, $s) => $q->where('title', 'like', "%{$s}%"))
            ->latest()
            ->paginate(20);

        return response()->json($props);
    }

    public function storePropertyOnBehalf(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'account_id' => ['required', 'integer', 'exists:realstate_accounts,id'],
            'title' => ['required', 'string', 'max:255'],
            'property_type_id' => ['nullable', 'integer', 'exists:realstate_property_types,id'],
            'description' => ['nullable', 'string'],
            'purpose' => ['required', 'in:sale,rent,lease'],
            'listing_mode' => ['nullable', 'in:single,multiple'],
            'location_mode' => ['nullable', 'in:same,different'],
            'price_type' => ['nullable', 'in:fixed,range,negotiable'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'price_max' => ['nullable', 'numeric', 'min:0'],
            'price_unit' => ['nullable', 'string', 'max:40'],
            'full_address' => ['nullable', 'string', 'max:500'],
            'province_id' => ['nullable', 'integer'],
            'province_name' => ['nullable', 'string'],
            'district_id' => ['nullable', 'integer'],
            'district_name' => ['nullable', 'string'],
            'municipality_id' => ['nullable', 'integer'],
            'municipality_name' => ['nullable', 'string'],
            'owners' => ['nullable'],
            'dynamic_fields' => ['nullable'],
            'units' => ['nullable'],
            'agent_ids' => ['nullable'],
            'is_featured' => ['nullable', 'boolean'],
        ]);

        foreach (['owners', 'dynamic_fields', 'units', 'agent_ids'] as $jsonField) {
            if (isset($validated[$jsonField]) && is_string($validated[$jsonField])) {
                $validated[$jsonField] = json_decode($validated[$jsonField], true) ?: [];
            }
        }

        $account = RealstateAccount::findOrFail($validated['account_id']);

        $imageFiles = $request->file('images') ?? [];
        $sitePlanFiles = $request->file('site_plans') ?? [];
        $documentFiles = $request->file('documents') ?? [];

        $created = $this->realstateService->createProperty(
            $account,
            $request->user(),
            $validated,
            is_array($imageFiles) ? $imageFiles : [$imageFiles],
            is_array($sitePlanFiles) ? $sitePlanFiles : [$sitePlanFiles],
            is_array($documentFiles) ? $documentFiles : [$documentFiles]
        );

        return response()->json([
            'message' => count($created) . ' property listing(s) created on behalf of ' . $account->company_name,
            'data' => $created,
        ], 201);
    }

    public function showProperty(int $id): JsonResponse
    {
        $prop = RealstateProperty::with(['account:id,company_name,account_type', 'propertyType:id,name,slug', 'agents:id,full_name'])
            ->findOrFail($id);

        return response()->json(['data' => $prop]);
    }

    public function updateProperty(Request $request, int $id): JsonResponse
    {
        $prop = RealstateProperty::findOrFail($id);
        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'purpose' => ['sometimes', 'in:sale,rent,lease'],
            'property_type_id' => ['nullable', 'integer', 'exists:realstate_property_types,id'],
            'description' => ['nullable', 'string'],
            'price_type' => ['sometimes', 'in:fixed,range,negotiable'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'price_max' => ['nullable', 'numeric', 'min:0'],
            'price_unit' => ['nullable', 'string', 'max:40'],
            'full_address' => ['nullable', 'string', 'max:500'],
            'status' => ['sometimes', 'in:available,under_offer,sold,rented'],
            'verification_status' => ['sometimes', 'in:pending,verified,rejected'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (! empty($validated['property_type_id'])) {
            $pt = RealstatePropertyType::find($validated['property_type_id']);
            if ($pt) {
                $validated['property_type_name'] = $pt->name;
            }
        }

        $prop->update($validated);

        return response()->json(['message' => 'Property updated.', 'data' => $prop->fresh(['account:id,company_name,account_type', 'propertyType:id,name'])]);
    }

    public function deleteProperty(int $id): JsonResponse
    {
        RealstateProperty::findOrFail($id)->delete();

        return response()->json(['message' => 'Property deleted.']);
    }
}
