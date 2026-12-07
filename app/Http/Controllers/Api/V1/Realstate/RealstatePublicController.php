<?php

namespace App\Http\Controllers\Api\V1\Realstate;

use App\Http\Controllers\Controller;
use App\Models\RealstateAccount;
use App\Models\RealstateFavorite;
use App\Models\RealstateInquiry;
use App\Models\RealstateNotificationSetting;
use App\Models\RealstateProperty;
use App\Models\RealstatePropertyType;
use App\Services\NotificationService;
use App\Services\RealstateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/**
 * @tags Realstate - Public
 */
class RealstatePublicController extends Controller
{
    public function __construct(
        protected RealstateService $realstateService,
        protected NotificationService $notificationService,
    ) {}

    public function propertyTypes(): JsonResponse
    {
        $this->realstateService->ensureDefaultPropertyTypes();

        return response()->json([
            'data' => RealstatePropertyType::where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function properties(Request $request): JsonResponse
    {
        $this->realstateService->ensureDefaultPropertyTypes();

        $query = RealstateProperty::with([
            'propertyType:id,name,slug,icon',
            'account:id,company_name,slug,account_type,verification_status,logo,phone',
            'agents:id,full_name,phone,email,avatar,designation',
        ])->where('is_active', true);

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('full_address', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('property_type_name', 'like', "%{$search}%");
            });
        }

        if ($purpose = $request->query('purpose')) {
            $query->where('purpose', $purpose);
        }

        if ($typeId = $request->query('property_type_id')) {
            $query->where('property_type_id', $typeId);
        }

        if ($typeSlug = $request->query('property_type')) {
            $query->whereHas('propertyType', fn ($q) => $q->where('slug', $typeSlug));
        }

        if ($districtId = $request->query('district_id')) {
            $query->where('district_id', $districtId);
        }

        if ($accountId = $request->query('account_id')) {
            $query->where('account_id', $accountId);
        }

        if ($accountType = $request->query('account_type')) {
            $query->whereHas('account', fn ($q) => $q->where('account_type', $accountType));
        }

        if ($request->boolean('verified_only')) {
            $query->where('verification_status', 'verified');
        }

        if ($request->boolean('featured')) {
            $query->where('is_featured', true);
        }

        if ($priceMin = $request->query('price_min')) {
            $query->where(function ($q) use ($priceMin) {
                $q->where('price', '>=', (float) $priceMin)
                    ->orWhere('price_max', '>=', (float) $priceMin);
            });
        }

        if ($priceMax = $request->query('price_max')) {
            $query->where('price', '<=', (float) $priceMax);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $sort = $request->query('sort', 'latest');
        match ($sort) {
            'price_asc' => $query->orderByRaw('COALESCE(price, 999999999999) ASC'),
            'price_desc' => $query->orderByRaw('COALESCE(price_max, price, 0) DESC'),
            'recent' => $query->latest(),
            default => $query->orderByDesc('is_featured')->latest(),
        };

        $perPage = min(max($request->integer('per_page', 12), 1), 50);
        $paginated = $query->paginate($perPage);
        $paginated->getCollection()->transform(function (RealstateProperty $prop) {
            if (! $prop->show_owners_public) {
                $prop->setAttribute('owners', []);
            }

            return $prop;
        });

        return response()->json($paginated);
    }

    public function showProperty(string $slug): JsonResponse
    {
        $property = RealstateProperty::with([
            'propertyType',
            'account:id,company_name,slug,account_type,verification_status,logo,phone,email,full_address',
            'agents:id,full_name,phone,email,avatar,designation,total_sales',
        ])->where('slug', $slug)->where('is_active', true)->firstOrFail();

        $property->increment('views_count');

        if (! $property->show_owners_public) {
            $property->setAttribute('owners', []);
        } else {
            $publicOwners = collect($property->owners ?? [])->map(fn ($o) => [
                'name' => $o['name'] ?? null,
                'phone' => $o['phone'] ?? null,
                'email' => $o['email'] ?? null,
                'address' => $o['address'] ?? null,
                'share_percent' => $o['share_percent'] ?? null,
            ])->values()->all();
            $property->setAttribute('owners', $publicOwners);
        }

        return response()->json(['data' => $property]);
    }

    public function partners(Request $request): JsonResponse
    {
        $type = $request->query('type');
        $search = $request->query('search');

        $accounts = RealstateAccount::withCount(['properties' => fn ($q) => $q->where('is_active', true), 'agents'])
            ->where('is_active', true)
            ->when($type, fn ($q) => $q->where('account_type', $type))
            ->when($search, fn ($q) => $q->where('company_name', 'like', "%{$search}%"))
            ->orderByDesc('verification_status')
            ->orderByDesc('is_featured')
            ->latest()
            ->paginate(18);

        return response()->json($accounts);
    }

    public function showPartner(string $slug): JsonResponse
    {
        $account = RealstateAccount::with([
            'agents' => fn ($q) => $q->where('is_active', true),
        ])->withCount('properties')
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        $properties = RealstateProperty::with('propertyType:id,name,slug')
            ->where('account_id', $account->id)
            ->where('is_active', true)
            ->latest()
            ->paginate(12);

        return response()->json([
            'data' => [
                'account' => $account,
                'properties' => $properties,
            ],
        ]);
    }

    public function submitInquiry(Request $request, int $id): JsonResponse
    {
        $property = RealstateProperty::with(['account', 'agents'])->findOrFail($id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'message' => ['required', 'string', 'max:2000'],
            'preferred_visit_date' => ['nullable', 'date'],
            'agent_id' => ['nullable', 'integer', 'exists:realstate_agents,id'],
        ]);

        $user = auth('sanctum')->user();
        $agentId = $validated['agent_id'] ?? $property->agents->first()?->id;

        $inquiry = RealstateInquiry::create([
            'property_id' => $property->id,
            'account_id' => $property->account_id,
            'agent_id' => $agentId,
            'user_id' => $user?->id,
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'],
            'message' => $validated['message'],
            'preferred_visit_date' => $validated['preferred_visit_date'] ?? null,
            'status' => 'new',
        ]);

        if ($property->account?->user_id) {
            $ownerUser = $property->account->user;
            $notifSettings = RealstateNotificationSetting::firstOrCreate(['user_id' => $property->account->user_id]);
            $isVisit = ! empty($validated['preferred_visit_date']);
            $shouldNotify = $isVisit ? $notifSettings->notify_visit_scheduled : $notifSettings->notify_new_inquiry;

            if ($shouldNotify) {
                $title = $isVisit ? 'New Site Visit Request' : 'New Property Inquiry';
                $msg = "{$validated['name']} inquired about {$property->title}" . ($isVisit ? " (Visit: {$validated['preferred_visit_date']})" : '') . '.';

                $this->notificationService->notifyUser(
                    $property->account->user_id,
                    'realstate',
                    'property_inquiry',
                    $title,
                    $msg,
                    ['property_id' => $property->id, 'inquiry_id' => $inquiry->id]
                );

                if ($notifSettings->email_notifications && $ownerUser?->email) {
                    try {
                        Mail::raw("{$msg}\n\nPhone: {$validated['phone']}\nMessage: {$validated['message']}", function ($m) use ($ownerUser, $title) {
                            $m->to($ownerUser->email)->subject("Liviq Real Estate: {$title}");
                        });
                    } catch (\Throwable) {
                        // Ignore mail failure if SMTP not configured
                    }
                }
            }
        }

        return response()->json([
            'message' => 'Your inquiry has been sent! The assigned representative will contact you shortly.',
            'data' => $inquiry,
        ], 201);
    }

    public function favorites(Request $request): JsonResponse
    {
        $favorites = RealstateFavorite::with([
            'property.propertyType:id,name,slug',
            'property.account:id,company_name,slug,account_type',
        ])->where('user_id', $request->user()->id)->latest()->get();

        return response()->json(['data' => $favorites]);
    }

    public function toggleFavorite(Request $request, int $id): JsonResponse
    {
        $property = RealstateProperty::with('account.user')->findOrFail($id);
        $existing = RealstateFavorite::where('user_id', $request->user()->id)
            ->where('property_id', $id)
            ->first();

        if ($existing) {
            $existing->delete();
            return response()->json(['favorited' => false, 'message' => 'Removed from favorites.']);
        }

        RealstateFavorite::create([
            'user_id' => $request->user()->id,
            'property_id' => $id,
        ]);

        if ($property->account?->user_id) {
            $notifSettings = RealstateNotificationSetting::firstOrCreate(['user_id' => $property->account->user_id]);
            if ($notifSettings->notify_property_favorited) {
                $this->notificationService->notifyUser(
                    $property->account->user_id,
                    'realstate',
                    'property_favorited',
                    'Property Saved to Favorites',
                    "{$request->user()->name} saved \"{$property->title}\" to their favorites.",
                    ['property_id' => $property->id]
                );
            }
        }

        return response()->json(['favorited' => true, 'message' => 'Saved to favorites.']);
    }
}
