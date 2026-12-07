<?php

namespace App\Http\Controllers\Api\V1\Realstate;

use App\Http\Controllers\Controller;
use App\Models\RealstateAccount;
use App\Models\RealstateAgencyMessage;
use App\Models\RealstateAgent;
use App\Models\RealstateAgentActivity;
use App\Models\RealstateInquiry;
use App\Models\RealstateNotificationSetting;
use App\Models\RealstateProperty;
use App\Models\RealstatePropertyType;
use App\Models\User;
use App\Services\RealstateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @tags Realstate - Agency / Builder / Developer / Agent Dashboard
 */
class RealstateDashboardController extends Controller
{
    public function __construct(protected RealstateService $realstateService) {}

    public function overview(Request $request): JsonResponse
    {
        $ctx = $this->realstateService->resolveUserContext($request->user());
        /** @var RealstateAccount|null $account */
        $account = $ctx['account'];
        /** @var RealstateAgent|null $agent */
        $agent = $ctx['agent'];

        if (! $account) {
            return response()->json([
                'data' => [
                    'account' => null,
                    'agent' => null,
                    'stats' => [
                        'total_properties' => 0,
                        'available_properties' => 0,
                        'sold_or_rented' => 0,
                        'total_agents' => 0,
                        'total_inquiries' => 0,
                    ],
                ],
            ]);
        }

        $propQuery = RealstateProperty::where('account_id', $account->id);
        if ($agent) {
            $propQuery->whereHas('agents', fn ($q) => $q->where('realstate_agents.id', $agent->id));
        }

        $inqQuery = RealstateInquiry::where('account_id', $account->id);
        if ($agent) {
            $inqQuery->where('agent_id', $agent->id);
        }

        return response()->json([
            'data' => [
                'account' => $account,
                'agent' => $agent,
                'profile_completion' => $account->getProfileCompletion(),
                'stats' => [
                    'total_properties' => (clone $propQuery)->count(),
                    'available_properties' => (clone $propQuery)->where('status', 'available')->count(),
                    'sold_or_rented' => (clone $propQuery)->whereIn('status', ['sold', 'rented'])->count(),
                    'total_agents' => RealstateAgent::where('agency_id', $account->id)->count(),
                    'total_inquiries' => (clone $inqQuery)->count(),
                    'new_inquiries' => (clone $inqQuery)->where('status', 'new')->count(),
                ],
            ],
        ]);
    }

    public function profile(Request $request): JsonResponse
    {
        $ctx = $this->realstateService->resolveUserContext($request->user());
        $account = $ctx['account'];

        return response()->json([
            'data' => [
                ...$ctx,
                'profile_completion' => $account ? $account->getProfileCompletion() : null,
            ],
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $ctx = $this->realstateService->resolveUserContext($user);

        if ($ctx['agent']) {
            $validated = $request->validate([
                'full_name' => ['required', 'string', 'max:255'],
                'phone' => ['required', 'string', 'max:30'],
                'designation' => ['nullable', 'string', 'max:100'],
                'license_number' => ['nullable', 'string', 'max:100'],
                'bio' => ['nullable', 'string'],
                'avatar' => ['nullable', 'file', 'image', 'max:4096'],
            ]);

            if ($request->file('avatar') instanceof UploadedFile) {
                $validated['avatar'] = '/storage/' . $request->file('avatar')->store('realstate/agents', 'public');
            }

            $ctx['agent']->update($validated);
            $user->update(['name' => $validated['full_name'], 'phone' => $validated['phone']]);

            return response()->json(['message' => 'Agent profile updated.', 'data' => $ctx['agent']->fresh()]);
        }

        /** @var RealstateAccount|null $account */
        $account = $ctx['account'];
        if (! $account) {
            return response()->json(['message' => 'Realstate account not found.'], 404);
        }

        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'phone' => ['required', 'string', 'max:30'],
            'website' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'owner_name' => ['nullable', 'string', 'max:255'],
            'owner_phone' => ['nullable', 'string', 'max:30'],
            'owner_email' => ['nullable', 'email'],
            'owner_citizenship_number' => ['nullable', 'string', 'max:80'],
            'registration_number' => ['nullable', 'string', 'max:80'],
            'pan_vat_number' => ['nullable', 'string', 'max:80'],
            'full_address' => ['nullable', 'string', 'max:500'],
            'province_id' => ['nullable', 'integer'],
            'province_name' => ['nullable', 'string'],
            'district_id' => ['nullable', 'integer'],
            'district_name' => ['nullable', 'string'],
            'municipality_id' => ['nullable', 'integer'],
            'municipality_name' => ['nullable', 'string'],
            'logo' => ['nullable'],
            'cover_image' => ['nullable'],
            'registration_certificate' => ['nullable'],
            'pan_vat_photo' => ['nullable'],
            'owner_id_photo' => ['nullable'],
            'owner_citizenship_front' => ['nullable'],
            'owner_citizenship_back' => ['nullable'],
            'owner_photo' => ['nullable'],
            'remove_logo' => ['nullable'],
            'remove_cover_image' => ['nullable'],
            'remove_registration_certificate' => ['nullable'],
            'remove_pan_vat_photo' => ['nullable'],
            'remove_owner_citizenship_front' => ['nullable'],
            'remove_owner_citizenship_back' => ['nullable'],
            'remove_owner_photo' => ['nullable'],
        ]);

        foreach (['logo', 'cover_image', 'registration_certificate', 'pan_vat_photo', 'owner_id_photo', 'owner_citizenship_front', 'owner_citizenship_back', 'owner_photo'] as $fileField) {
            if (! empty($validated["remove_{$fileField}"])) {
                $validated[$fileField] = null;
            } elseif ($request->file($fileField) instanceof UploadedFile) {
                $validated[$fileField] = '/storage/' . $request->file($fileField)->store("realstate/{$fileField}", 'public');
            } else {
                unset($validated[$fileField]);
            }
            unset($validated["remove_{$fileField}"]);
        }

        if ($account->verification_status === 'rejected') {
            $validated['verification_status'] = 'pending';
        }

        $account->update($validated);
        $fresh = $account->fresh();

        return response()->json([
            'message' => 'Company profile & documents updated.',
            'data' => $fresh,
            'profile_completion' => $fresh->getProfileCompletion(),
        ]);
    }

    public function properties(Request $request): JsonResponse
    {
        $ctx = $this->realstateService->resolveUserContext($request->user());
        $account = $ctx['account'];
        $agent = $ctx['agent'];

        if (! $account) {
            return response()->json(['data' => []]);
        }

        $properties = RealstateProperty::with([
            'propertyType:id,name,slug',
            'agents:id,full_name,phone,email,avatar',
        ])
            ->where('account_id', $account->id)
            ->when($agent, fn ($q) => $q->whereHas('agents', fn ($sub) => $sub->where('realstate_agents.id', $agent->id)))
            ->latest()
            ->paginate(20);

        return response()->json($properties);
    }

    public function storeProperty(Request $request): JsonResponse
    {
        $ctx = $this->realstateService->resolveUserContext($request->user());
        $account = $ctx['account'];
        $agent = $ctx['agent'];

        if (! $account) {
            return response()->json(['message' => 'Realstate company account not found.'], 422);
        }

        if ($account->verification_status !== 'verified') {
            return response()->json([
                'message' => "Your account is currently {$account->verification_status}. Superadmin verification is required before publishing properties.",
            ], 422);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'property_type_id' => ['nullable', 'integer', 'exists:realstate_property_types,id'],
            'property_type_name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'purpose' => ['required', 'in:sale,rent,lease'],
            'listing_mode' => ['nullable', 'in:single,multiple'],
            'location_mode' => ['nullable', 'in:same,different'],
            'unit_label' => ['nullable', 'string', 'max:100'],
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
            'ward' => ['nullable', 'string', 'max:20'],
            'street_address' => ['nullable', 'string'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'video_url' => ['nullable', 'string', 'max:500'],
            'owners' => ['nullable'],
            'show_owners_public' => ['nullable', 'boolean'],
            'dynamic_fields' => ['nullable'],
            'units' => ['nullable'],
            'agent_ids' => ['nullable'],
        ]);

        foreach (['owners', 'dynamic_fields', 'units', 'agent_ids'] as $jsonField) {
            if (isset($validated[$jsonField]) && is_string($validated[$jsonField])) {
                $validated[$jsonField] = json_decode($validated[$jsonField], true) ?: [];
            }
        }

        if (
            ($validated['price_type'] ?? 'fixed') === 'range' &&
            isset($validated['price'], $validated['price_max']) &&
            (float) $validated['price_max'] < (float) $validated['price']
        ) {
            return response()->json([
                'message' => 'Maximum price must be greater than or equal to minimum price.',
            ], 422);
        }

        $imageFiles = $request->file('images') ?? [];
        $sitePlanFiles = $request->file('site_plans') ?? [];
        $documentFiles = $request->file('documents') ?? [];

        $created = $this->realstateService->createProperty(
            $account,
            $request->user(),
            $validated,
            is_array($imageFiles) ? $imageFiles : [$imageFiles],
            is_array($sitePlanFiles) ? $sitePlanFiles : [$sitePlanFiles],
            is_array($documentFiles) ? $documentFiles : [$documentFiles],
            $agent
        );

        return response()->json([
            'message' => count($created) . ' property listing(s) published!',
            'data' => $created,
        ], 201);
    }

    public function bulkStoreProperties(Request $request): JsonResponse
    {
        $ctx = $this->realstateService->resolveUserContext($request->user());
        $account = $ctx['account'];

        if (! $account) {
            return response()->json(['message' => 'Realstate account not found.'], 422);
        }
        if ($account->verification_status !== 'verified') {
            return response()->json([
                'message' => "Account must be verified by Superadmin before bulk adding properties.",
            ], 422);
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.title' => ['required', 'string', 'max:255'],
            'items.*.property_type_id' => ['nullable', 'integer', 'exists:realstate_property_types,id'],
            'items.*.property_type_name' => ['nullable', 'string', 'max:120'],
            'items.*.purpose' => ['required', 'in:sale,rent,lease'],
            'items.*.status' => ['nullable', 'in:available,under_offer,sold,rented'],
            'items.*.price_type' => ['nullable', 'in:fixed,range,negotiable'],
            'items.*.price' => ['nullable', 'numeric', 'min:0'],
            'items.*.price_max' => ['nullable', 'numeric', 'min:0'],
            'items.*.price_unit' => ['nullable', 'string', 'max:40'],
            'items.*.full_address' => ['nullable', 'string', 'max:500'],
            'items.*.province_id' => ['nullable', 'integer'],
            'items.*.province_name' => ['nullable', 'string', 'max:120'],
            'items.*.district_id' => ['nullable', 'integer'],
            'items.*.district_name' => ['nullable', 'string', 'max:120'],
            'items.*.municipality_id' => ['nullable', 'integer'],
            'items.*.municipality_name' => ['nullable', 'string', 'max:120'],
            'items.*.ward' => ['nullable', 'string', 'max:20'],
            'items.*.street_address' => ['nullable', 'string', 'max:255'],
            'items.*.latitude' => ['nullable', 'numeric'],
            'items.*.longitude' => ['nullable', 'numeric'],
            'items.*.video_url' => ['nullable', 'string', 'max:500'],
            'items.*.unit_label' => ['nullable', 'string', 'max:100'],
            'items.*.description' => ['nullable', 'string'],
            'items.*.dynamic_fields' => ['nullable', 'array'],
            'items.*.owners' => ['nullable', 'array'],
            'items.*.show_owners_public' => ['nullable', 'boolean'],
            'items.*.agent_ids' => ['nullable', 'array'],
        ]);

        $bulkGroupId = Str::uuid()->toString();
        $created = [];
        $allTypes = RealstatePropertyType::all();

        DB::transaction(function () use ($validated, $account, $request, $bulkGroupId, $allTypes, &$created) {
            foreach ($validated['items'] as $item) {
                if (empty($item['property_type_id']) && ! empty($item['property_type_name'])) {
                    $needle = Str::lower(trim($item['property_type_name']));
                    $matched = $allTypes->first(
                        fn ($pt) => Str::lower($pt->name) === $needle || Str::lower($pt->slug) === $needle
                    );
                    if ($matched) {
                        $item['property_type_id'] = $matched->id;
                    }
                }

                $props = $this->realstateService->createProperty(
                    $account,
                    $request->user(),
                    array_merge($item, ['listing_mode' => 'multiple', 'bulk_group_id' => $bulkGroupId]),
                );
                array_push($created, ...$props);
            }
        });

        return response()->json([
            'message' => count($created) . ' properties created in bulk!',
            'data' => $created,
        ], 201);
    }

    public function showProperty(Request $request, int $id): JsonResponse
    {
        $ctx = $this->realstateService->resolveUserContext($request->user());
        $account = $ctx['account'];

        $property = RealstateProperty::with(['propertyType:id,name,slug,fields_schema', 'agents:id,full_name,phone,email,avatar'])
            ->when($account, fn ($q) => $q->where('account_id', $account->id))
            ->when(! $account && $request->user()->role !== 'superadmin', fn ($q) => $q->whereRaw('1 = 0'))
            ->findOrFail($id);

        return response()->json(['data' => $property]);
    }

    public function updateProperty(Request $request, int $id): JsonResponse
    {
        $ctx = $this->realstateService->resolveUserContext($request->user());
        $account = $ctx['account'];

        $property = RealstateProperty::query()
            ->when($account, fn ($q) => $q->where('account_id', $account->id))
            ->when(! $account && $request->user()->role !== 'superadmin', fn ($q) => $q->whereRaw('1 = 0'))
            ->findOrFail($id);

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'property_type_id' => ['nullable', 'integer', 'exists:realstate_property_types,id'],
            'property_type_name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'purpose' => ['sometimes', 'in:sale,rent,lease'],
            'unit_label' => ['nullable', 'string', 'max:100'],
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
            'ward' => ['nullable', 'string', 'max:20'],
            'street_address' => ['nullable', 'string'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'video_url' => ['nullable', 'string', 'max:500'],
            'status' => ['sometimes', 'in:available,under_offer,sold,rented'],
            'is_active' => ['sometimes', 'boolean'],
            'owners' => ['nullable'],
            'show_owners_public' => ['nullable', 'boolean'],
            'dynamic_fields' => ['nullable'],
            'agent_ids' => ['sometimes'],
            'existing_images' => ['nullable'],
            'existing_site_plans' => ['nullable'],
            'existing_documents' => ['nullable'],
        ]);

        foreach (['owners', 'dynamic_fields', 'agent_ids', 'existing_images', 'existing_site_plans', 'existing_documents'] as $jsonField) {
            if (isset($validated[$jsonField]) && is_string($validated[$jsonField])) {
                $validated[$jsonField] = json_decode($validated[$jsonField], true) ?: [];
            }
        }

        if (
            ($validated['price_type'] ?? $property->price_type) === 'range' &&
            isset($validated['price'], $validated['price_max']) &&
            (float) $validated['price_max'] < (float) $validated['price']
        ) {
            return response()->json([
                'message' => 'Maximum price must be greater than or equal to minimum price.',
            ], 422);
        }

        $updateData = collect($validated)->except([
            'agent_ids',
            'existing_images',
            'existing_site_plans',
            'existing_documents',
        ])->all();

        if (! empty($validated['property_type_id'])) {
            $pt = RealstatePropertyType::find($validated['property_type_id']);
            if ($pt) {
                $updateData['property_type_name'] = $pt->name;
            }
        }

        if ($request->has('existing_images') || $request->hasFile('images')) {
            $keptImages = is_array($validated['existing_images'] ?? null) ? $validated['existing_images'] : ($property->images ?? []);
            $imageFiles = $request->file('images') ?? [];
            $newImages = $this->realstateService->storeUploadedFiles(
                is_array($imageFiles) ? $imageFiles : [$imageFiles],
                'realstate/properties/images'
            );
            $updateData['images'] = array_values(array_merge($keptImages, $newImages));
        }

        if ($request->has('existing_site_plans') || $request->hasFile('site_plans')) {
            $keptPlans = is_array($validated['existing_site_plans'] ?? null) ? $validated['existing_site_plans'] : ($property->site_plans ?? []);
            $planFiles = $request->file('site_plans') ?? [];
            $newPlans = $this->realstateService->storeUploadedFiles(
                is_array($planFiles) ? $planFiles : [$planFiles],
                'realstate/properties/site_plans'
            );
            $updateData['site_plans'] = array_values(array_merge($keptPlans, $newPlans));
        }

        if ($request->has('existing_documents') || $request->hasFile('documents')) {
            $keptDocs = is_array($validated['existing_documents'] ?? null) ? $validated['existing_documents'] : ($property->documents ?? []);
            $docFiles = $request->file('documents') ?? [];
            $newDocs = $this->realstateService->storeUploadedFiles(
                is_array($docFiles) ? $docFiles : [$docFiles],
                'realstate/properties/documents'
            );
            $updateData['documents'] = array_values(array_merge($keptDocs, $newDocs));
        }

        $property->update($updateData);

        if (isset($validated['agent_ids']) && is_array($validated['agent_ids']) && $account) {
            $validAgentIds = RealstateAgent::where('agency_id', $account->id)
                ->whereIn('id', $validated['agent_ids'])
                ->pluck('id')
                ->all();
            $property->agents()->sync($validAgentIds);
        }

        return response()->json([
            'message' => 'Property updated.',
            'data' => $property->fresh(['propertyType:id,name,slug', 'agents:id,full_name,phone,email,avatar']),
        ]);
    }

    public function deleteProperty(Request $request, int $id): JsonResponse
    {
        $ctx = $this->realstateService->resolveUserContext($request->user());
        RealstateProperty::where('account_id', $ctx['account']?->id)->findOrFail($id)->delete();

        return response()->json(['message' => 'Property deleted.']);
    }

    // --- Agency Agents Management ---
    public function agents(Request $request): JsonResponse
    {
        $ctx = $this->realstateService->resolveUserContext($request->user());
        $account = $ctx['account'];

        if (! $account || $account->account_type !== 'agency') {
            return response()->json(['data' => []]);
        }

        $agents = RealstateAgent::withCount('properties')
            ->where('agency_id', $account->id)
            ->latest()
            ->get();

        return response()->json(['data' => $agents]);
    }

    public function storeAgent(Request $request): JsonResponse
    {
        $ctx = $this->realstateService->resolveUserContext($request->user());
        $account = $ctx['account'];

        if (! $account || $account->account_type !== 'agency') {
            return response()->json(['message' => 'Only agencies can create agents.'], 403);
        }

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:30', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:8'],
            'designation' => ['nullable', 'string', 'max:100'],
            'license_number' => ['nullable', 'string', 'max:100'],
            'bio' => ['nullable', 'string'],
        ]);

        $agent = DB::transaction(function () use ($validated, $account) {
            $user = User::create([
                'name' => $validated['full_name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'],
                'password' => $validated['password'],
                'role' => 'agent',
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'is_active' => true,
            ]);

            $ag = RealstateAgent::create([
                'agency_id' => $account->id,
                'user_id' => $user->id,
                'full_name' => $validated['full_name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'],
                'designation' => $validated['designation'] ?? 'Property Agent',
                'license_number' => $validated['license_number'] ?? null,
                'bio' => $validated['bio'] ?? null,
                'is_active' => true,
            ]);

            RealstateAgentActivity::create([
                'agency_id' => $account->id,
                'agent_id' => $ag->id,
                'action' => 'agent_joined',
                'description' => "Agent {$ag->full_name} joined {$account->company_name}.",
            ]);

            return $ag;
        });

        return response()->json(['message' => 'Agent account created.', 'data' => $agent], 201);
    }

    public function agentHistory(Request $request, int $agentId): JsonResponse
    {
        $ctx = $this->realstateService->resolveUserContext($request->user());
        $agent = RealstateAgent::with(['properties:id,title,slug,status,price,price_unit'])
            ->where('agency_id', $ctx['account']?->id)
            ->findOrFail($agentId);

        $activities = RealstateAgentActivity::with('property:id,title,slug')
            ->where('agent_id', $agent->id)
            ->latest()
            ->limit(50)
            ->get();

        return response()->json([
            'data' => [
                'agent' => $agent,
                'activities' => $activities,
            ],
        ]);
    }

    // --- Internal Agency Communication ---
    public function messages(Request $request): JsonResponse
    {
        $ctx = $this->realstateService->resolveUserContext($request->user());
        $account = $ctx['account'];

        if (! $account || $account->account_type !== 'agency') {
            return response()->json(['data' => []]);
        }

        $messages = RealstateAgencyMessage::with(['sender:id,name,role,avatar', 'property:id,title,slug'])
            ->where('agency_id', $account->id)
            ->when($request->query('property_id'), fn ($q, $pid) => $q->where('property_id', $pid))
            ->latest()
            ->limit(100)
            ->get()
            ->reverse()
            ->values();

        return response()->json(['data' => $messages]);
    }

    public function sendMessage(Request $request): JsonResponse
    {
        $ctx = $this->realstateService->resolveUserContext($request->user());
        $account = $ctx['account'];

        if (! $account || $account->account_type !== 'agency') {
            return response()->json(['message' => 'Agency team communication is only available for agencies and their agents.'], 403);
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'property_id' => ['nullable', 'integer', 'exists:realstate_properties,id'],
        ]);

        $msg = $this->realstateService->postAgencyMessage(
            $account,
            $request->user(),
            $validated['message'],
            $validated['property_id'] ?? null
        );

        return response()->json(['data' => $msg], 201);
    }

    // --- Inquiries & Deals ---
    public function inquiries(Request $request): JsonResponse
    {
        $ctx = $this->realstateService->resolveUserContext($request->user());
        $account = $ctx['account'];
        $agent = $ctx['agent'];

        $inquiries = RealstateInquiry::with(['property:id,title,slug,price,price_unit', 'agent:id,full_name'])
            ->where('account_id', $account?->id)
            ->when($agent, fn ($q) => $q->where('agent_id', $agent->id))
            ->latest()
            ->paginate(20);

        return response()->json($inquiries);
    }

    public function updateInquiry(Request $request, int $id): JsonResponse
    {
        $ctx = $this->realstateService->resolveUserContext($request->user());
        $account = $ctx['account'];

        $inquiry = RealstateInquiry::where('account_id', $account?->id)->findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', 'in:new,contacted,visit_scheduled,closed_won,closed_lost'],
            'notes' => ['nullable', 'string'],
            'sale_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $prevStatus = $inquiry->status;
        $inquiry->update([
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? $inquiry->notes,
        ]);

        if ($validated['status'] === 'closed_won' && $prevStatus !== 'closed_won' && $inquiry->agent_id && $account) {
            $agent = RealstateAgent::find($inquiry->agent_id);
            if ($agent) {
                $amount = (float) ($validated['sale_amount'] ?? $inquiry->property?->price ?? 0);
                $agent->increment('total_sales');
                if ($amount > 0) {
                    $agent->increment('total_revenue', $amount);
                }
                RealstateAgentActivity::create([
                    'agency_id' => $account->id,
                    'agent_id' => $agent->id,
                    'property_id' => $inquiry->property_id,
                    'action' => 'deal_closed',
                    'description' => "Closed deal for {$inquiry->name}" . ($inquiry->property ? " ({$inquiry->property->title})" : ''),
                    'meta' => ['amount' => $amount],
                ]);
            }
        }

        return response()->json(['message' => 'Inquiry updated.', 'data' => $inquiry->fresh()]);
    }

    public function getNotificationSettings(Request $request): JsonResponse
    {
        $settings = RealstateNotificationSetting::firstOrCreate(
            ['user_id' => $request->user()->id],
            [
                'notify_new_inquiry' => true,
                'notify_visit_scheduled' => true,
                'notify_property_favorited' => false,
                'notify_verification_updates' => true,
                'email_notifications' => true,
                'sms_notifications' => false,
            ]
        );

        return response()->json(['data' => $settings]);
    }

    public function updateNotificationSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'notify_new_inquiry' => ['sometimes', 'boolean'],
            'notify_visit_scheduled' => ['sometimes', 'boolean'],
            'notify_property_favorited' => ['sometimes', 'boolean'],
            'notify_verification_updates' => ['sometimes', 'boolean'],
            'email_notifications' => ['sometimes', 'boolean'],
            'sms_notifications' => ['sometimes', 'boolean'],
        ]);

        $settings = RealstateNotificationSetting::firstOrCreate(['user_id' => $request->user()->id]);
        $settings->update($validated);

        return response()->json([
            'message' => 'Notification settings updated.',
            'data' => $settings->fresh(),
        ]);
    }
}
