<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessClaim;
use App\Models\BusinessReport;
use App\Models\Category;
use App\Models\Permission;
use App\Models\RealstateAccount;
use App\Models\RealstateInquiry;
use App\Models\RealstateProperty;
use App\Models\RealstatePropertyType;
use App\Models\Role;
use App\Models\SiteVisit;
use App\Models\User;
use App\Repositories\Contracts\BusinessRepositoryInterface;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SuperadminService
{
    public function __construct(
        protected BusinessRepositoryInterface $businessRepo,
        protected CategoryRepositoryInterface $categoryRepo,
        protected UserRepositoryInterface $userRepo,
        protected NotificationService $notificationService,
    ) {}

    public function getModuleDashboardStats(string $module): array
    {
        if ($module === 'business') {
            $recentUsers = User::whereIn('role', ['business', 'user'])
                ->latest()
                ->take(5)
                ->get(['id', 'name', 'email', 'phone', 'role', 'email_verified_at', 'phone_verified_at', 'is_active', 'created_at'])
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'phone' => $u->phone,
                    'role' => $u->role,
                    'email_verified' => ! is_null($u->email_verified_at),
                    'phone_verified' => ! is_null($u->phone_verified_at),
                    'is_verified' => ! is_null($u->email_verified_at) || ! is_null($u->phone_verified_at),
                    'is_active' => $u->is_active,
                    'created_at' => $u->created_at?->toISOString(),
                ]);

            $days = 14;
            $startDate = Carbon::now()->subDays($days - 1)->startOfDay();

            $usersByDay = User::whereIn('role', ['business', 'user'])
                ->where('created_at', '>=', $startDate)
                ->selectRaw('DATE(created_at) as d, COUNT(*) as c')
                ->groupBy('d')
                ->pluck('c', 'd');

            $businessesByDay = Business::where('created_at', '>=', $startDate)
                ->selectRaw('DATE(created_at) as d, COUNT(*) as c')
                ->groupBy('d')
                ->pluck('c', 'd');

            $visitsByDay = SiteVisit::where('module', 'business')
                ->where('created_at', '>=', $startDate)
                ->selectRaw('DATE(created_at) as d, COUNT(*) as c')
                ->groupBy('d')
                ->pluck('c', 'd');

            $growthChart = [];
            for ($i = 0; $i < $days; $i++) {
                $dateObj = $startDate->copy()->addDays($i);
                $d = $dateObj->format('Y-m-d');
                $growthChart[] = [
                    'date' => $d,
                    'label' => $dateObj->format('M d'),
                    'users' => (int) ($usersByDay[$d] ?? 0),
                    'businesses' => (int) ($businessesByDay[$d] ?? 0),
                    'visits' => (int) ($visitsByDay[$d] ?? 0),
                ];
            }

            return [
                'module' => 'business',
                'total_businesses' => Business::count(),
                'pending_verifications' => Business::where('verification_status', 'pending')->count(),
                'ongoing_verifications' => Business::where('verification_status', 'ongoing')->count(),
                'verified_businesses' => Business::where('verification_status', 'verified')->count(),
                'pending_claims' => BusinessClaim::where('status', 'pending')->count(),
                'pending_reports' => BusinessReport::where('status', 'pending')->count(),
                'total_categories' => Category::where('module', 'business')->count(),
                'business_owners' => User::where('role', 'business')->count(),
                'total_platform_users' => User::whereIn('role', ['business', 'user'])->count(),
                'today_visits' => SiteVisit::where('module', 'business')->whereDate('created_at', Carbon::today())->count(),
                'total_visits_30d' => SiteVisit::where('module', 'business')->where('created_at', '>=', Carbon::now()->subDays(30))->count(),
                'recent_users' => $recentUsers,
                'growth_chart' => $growthChart,
            ];
        }

        if ($module === 'realstate') {
            return [
                'module' => 'realstate',
                'total_accounts' => RealstateAccount::count(),
                'pending_verifications' => RealstateAccount::where('verification_status', 'pending')->count(),
                'verified_accounts' => RealstateAccount::where('verification_status', 'verified')->count(),
                'total_properties' => RealstateProperty::count(),
                'available_properties' => RealstateProperty::where('status', 'available')->count(),
                'total_property_types' => RealstatePropertyType::count(),
                'total_inquiries' => RealstateInquiry::count(),
                'total_categories' => Category::where('module', 'realstate')->count(),
            ];
        }

        // Other modules (sharing, living) are strictly isolated
        return [
            'module' => $module,
            'status' => 'isolated_module_ready',
            'total_categories' => Category::where('module', $module)->count(),
        ];
    }

    public function updateBusinessVerification(int $businessId, User $admin, string $status, ?string $notes = null): Business
    {
        /** @var Business $business */
        $business = $this->businessRepo->findOrFail($businessId);

        $updateData = [
            'verification_status' => $status,
            'verification_notes' => $notes,
        ];

        if ($status === 'verified') {
            $updateData['verified_at'] = now();
            $updateData['verified_by'] = $admin->id;
        }

        $updated = $this->businessRepo->update($business->id, $updateData);

        if ($updated->owner) {
            $this->notificationService->notifyBusinessOwner(
                $updated->owner,
                'notify_verification_updates',
                'verification_status_changed',
                'Business Verification Status Updated',
                "Your business {$updated->name} status is now: " . strtoupper($status) . ($notes ? " ({$notes})" : '.'),
                ['business_id' => $updated->id, 'status' => $status]
            );
        }

        return $updated;
    }

    public function reviewClaim(int $claimId, User $admin, string $status): BusinessClaim
    {
        return DB::transaction(function () use ($claimId, $admin, $status) {
            $claim = BusinessClaim::with(['business', 'user'])->findOrFail($claimId);
            $claim->update([
                'status' => $status,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            if ($status === 'approved' && $claim->business) {
                $bizUpdate = [
                    'user_id' => $claim->user_id,
                    'is_claimed' => true,
                    'verification_status' => 'verified',
                    'verified_at' => now(),
                    'verified_by' => $admin->id,
                ];
                if ($claim->pan_vat_number && empty($claim->business->pan_vat_number)) {
                    $bizUpdate['pan_vat_number'] = $claim->pan_vat_number;
                }
                if ($claim->registration_number && empty($claim->business->registration_number)) {
                    $bizUpdate['registration_number'] = $claim->registration_number;
                }
                $claim->business->update($bizUpdate);

                if ($claim->user && $claim->user->role === 'user') {
                    $claim->user->update(['role' => 'business']);
                }
            }

            $this->notificationService->notifyUser(
                $claim->user_id,
                'business',
                'claim_reviewed',
                'Business Claim ' . ucfirst($status),
                "Your claim for {$claim->business->name} was {$status}.",
                ['business_id' => $claim->business_id, 'claim_id' => $claim->id]
            );

            return $claim->fresh(['business', 'user']);
        });
    }

    public function createCategory(array $data): Category
    {
        return $this->categoryRepo->create([
            'module' => $data['module'] ?? 'business',
            'name' => $data['name'],
            'slug' => Str::slug($data['name']) . '-' . Str::lower(Str::random(4)),
            'icon' => $data['icon'] ?? null,
            'image' => $data['image'] ?? null,
            'description' => $data['description'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'show_on_home' => $data['show_on_home'] ?? true,
            'is_active' => $data['is_active'] ?? true,
            'is_custom' => false,
        ]);
    }

    public function createOrUpdateRole(array $data, ?int $roleId = null): Role
    {
        return DB::transaction(function () use ($data, $roleId) {
            $role = $roleId
                ? Role::findOrFail($roleId)
                : new Role();

            $role->fill([
                'name' => $data['name'],
                'slug' => $data['slug'] ?? Str::slug($data['name']),
                'module' => $data['module'] ?? 'all',
                'description' => $data['description'] ?? null,
            ]);
            $role->save();

            if (isset($data['permission_ids']) && is_array($data['permission_ids'])) {
                $role->permissions()->sync($data['permission_ids']);
            }

            return $role->load('permissions');
        });
    }

    public function getAllPermissions(?string $module = null)
    {
        return Permission::query()
            ->when($module && $module !== 'all', fn ($q) => $q->whereIn('module', ['all', $module]))
            ->orderBy('group')
            ->orderBy('name')
            ->get();
    }
}
