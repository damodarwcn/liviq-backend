<?php

namespace App\Http\Controllers\Api\V1\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\SiteVisit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Analytics
 */
class AnalyticsController extends Controller
{
    public function track(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module' => ['nullable', 'in:business,realstate,sharing,living'],
            'path' => ['required', 'string', 'max:255'],
            'page_title' => ['nullable', 'string', 'max:255'],
            'business_id' => ['nullable', 'integer', 'exists:businesses,id'],
            'referrer' => ['nullable', 'string', 'max:500'],
            'utm_source' => ['nullable', 'string', 'max:100'],
            'utm_medium' => ['nullable', 'string', 'max:100'],
            'utm_campaign' => ['nullable', 'string', 'max:100'],
            'session_id' => ['nullable', 'string', 'max:100'],
        ]);

        $ua = $request->userAgent() ?? '';
        [$deviceType, $browser, $os] = $this->parseUserAgent($ua);

        $userId = auth('sanctum')->id();

        SiteVisit::create([
            'module' => $validated['module'] ?? 'business',
            'session_id' => $validated['session_id'] ?? null,
            'user_id' => $userId,
            'business_id' => $validated['business_id'] ?? null,
            'path' => $validated['path'],
            'page_title' => $validated['page_title'] ?? null,
            'referrer' => $validated['referrer'] ?? null,
            'utm_source' => $validated['utm_source'] ?? null,
            'utm_medium' => $validated['utm_medium'] ?? null,
            'utm_campaign' => $validated['utm_campaign'] ?? null,
            'device_type' => $deviceType,
            'browser' => $browser,
            'os' => $os,
            'ip_address' => $request->ip(),
        ]);

        return response()->json(['status' => 'ok'], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');
        $range = $request->query('range', '30d');
        $days = match ($range) {
            '7d' => 7,
            '90d' => 90,
            default => 30,
        };

        $startDate = Carbon::now()->subDays($days - 1)->startOfDay();
        $baseQuery = SiteVisit::where('module', $module)->where('created_at', '>=', $startDate);

        $totalVisits = (clone $baseQuery)->count();
        $uniqueVisitors = (clone $baseQuery)
            ->selectRaw('COUNT(DISTINCT COALESCE(session_id, ip_address)) as c')
            ->value('c') ?? 0;
        $authenticatedVisits = (clone $baseQuery)->whereNotNull('user_id')->count();
        $guestVisits = $totalVisits - $authenticatedVisits;
        $todayVisits = SiteVisit::where('module', $module)
            ->whereDate('created_at', Carbon::today())
            ->count();

        $newUsersInRange = User::whereIn('role', ['business', 'user'])
            ->where('created_at', '>=', $startDate)
            ->count();

        // Daily time-series
        $visitsByDay = (clone $baseQuery)
            ->selectRaw('DATE(created_at) as d, COUNT(*) as visits, COUNT(DISTINCT COALESCE(session_id, ip_address)) as unique_visitors')
            ->groupBy('d')
            ->get()
            ->keyBy('d');

        $usersByDay = User::whereIn('role', ['business', 'user'])
            ->where('created_at', '>=', $startDate)
            ->selectRaw('DATE(created_at) as d, COUNT(*) as c')
            ->groupBy('d')
            ->pluck('c', 'd');

        $dailySeries = [];
        for ($i = 0; $i < $days; $i++) {
            $dateObj = $startDate->copy()->addDays($i);
            $d = $dateObj->format('Y-m-d');
            $row = $visitsByDay->get($d);
            $dailySeries[] = [
                'date' => $d,
                'label' => $dateObj->format('M d'),
                'visits' => (int) ($row->visits ?? 0),
                'unique_visitors' => (int) ($row->unique_visitors ?? 0),
                'new_users' => (int) ($usersByDay[$d] ?? 0),
            ];
        }

        // Top pages
        $topPages = (clone $baseQuery)
            ->selectRaw('path, COUNT(*) as visits, COUNT(DISTINCT COALESCE(session_id, ip_address)) as unique_visitors')
            ->groupBy('path')
            ->orderByDesc('visits')
            ->limit(10)
            ->get();

        // Top businesses viewed
        $topBusinesses = (clone $baseQuery)
            ->whereNotNull('business_id')
            ->selectRaw('business_id, COUNT(*) as visits')
            ->groupBy('business_id')
            ->orderByDesc('visits')
            ->limit(10)
            ->with('business:id,name,slug,verification_status')
            ->get()
            ->map(fn ($r) => [
                'business_id' => $r->business_id,
                'name' => $r->business?->name ?? 'Unknown',
                'slug' => $r->business?->slug,
                'verification_status' => $r->business?->verification_status,
                'visits' => (int) $r->visits,
            ]);

        // Device, Browser, OS, Referrers
        $devices = (clone $baseQuery)
            ->selectRaw("COALESCE(device_type, 'desktop') as name, COUNT(*) as count")
            ->groupBy('name')
            ->orderByDesc('count')
            ->get();

        $browsers = (clone $baseQuery)
            ->selectRaw("COALESCE(browser, 'Unknown') as name, COUNT(*) as count")
            ->groupBy('name')
            ->orderByDesc('count')
            ->limit(8)
            ->get();

        $operatingSystems = (clone $baseQuery)
            ->selectRaw("COALESCE(os, 'Unknown') as name, COUNT(*) as count")
            ->groupBy('name')
            ->orderByDesc('count')
            ->limit(8)
            ->get();

        $referrers = (clone $baseQuery)
            ->selectRaw("COALESCE(NULLIF(utm_source, ''), NULLIF(referrer, ''), 'Direct') as source, COUNT(*) as count")
            ->groupBy('source')
            ->orderByDesc('count')
            ->limit(10)
            ->get();

        // User registration breakdown
        $userBreakdown = [
            'total' => User::whereIn('role', ['business', 'user'])->count(),
            'business_owners' => User::where('role', 'business')->count(),
            'normal_users' => User::where('role', 'user')->count(),
            'verified_users' => User::whereIn('role', ['business', 'user'])
                ->where(fn ($q) => $q->whereNotNull('email_verified_at')->orWhereNotNull('phone_verified_at'))
                ->count(),
            'unverified_users' => User::whereIn('role', ['business', 'user'])
                ->whereNull('email_verified_at')
                ->whereNull('phone_verified_at')
                ->count(),
            'total_businesses' => Business::count(),
        ];

        // Recent visitor activity
        $recentVisits = SiteVisit::with(['user:id,name,email,role', 'business:id,name'])
            ->where('module', $module)
            ->latest()
            ->limit(25)
            ->get();

        return response()->json([
            'data' => [
                'range' => $range,
                'days' => $days,
                'summary' => [
                    'total_visits' => $totalVisits,
                    'unique_visitors' => (int) $uniqueVisitors,
                    'authenticated_visits' => $authenticatedVisits,
                    'guest_visits' => $guestVisits,
                    'today_visits' => $todayVisits,
                    'avg_daily_visits' => $days > 0 ? round($totalVisits / $days, 1) : 0,
                    'new_users_in_range' => $newUsersInRange,
                ],
                'daily_series' => $dailySeries,
                'top_pages' => $topPages,
                'top_businesses' => $topBusinesses,
                'devices' => $devices,
                'browsers' => $browsers,
                'operating_systems' => $operatingSystems,
                'referrers' => $referrers,
                'user_breakdown' => $userBreakdown,
                'recent_visits' => $recentVisits,
            ],
        ]);
    }

    protected function parseUserAgent(string $ua): array
    {
        $lower = strtolower($ua);

        $device = 'desktop';
        if (str_contains($lower, 'ipad') || str_contains($lower, 'tablet')) {
            $device = 'tablet';
        } elseif (str_contains($lower, 'mobile') || str_contains($lower, 'android') || str_contains($lower, 'iphone')) {
            $device = 'mobile';
        }

        $browser = 'Other';
        if (str_contains($lower, 'edg/')) {
            $browser = 'Edge';
        } elseif (str_contains($lower, 'chrome') && ! str_contains($lower, 'edg')) {
            $browser = 'Chrome';
        } elseif (str_contains($lower, 'safari') && ! str_contains($lower, 'chrome')) {
            $browser = 'Safari';
        } elseif (str_contains($lower, 'firefox')) {
            $browser = 'Firefox';
        } elseif (str_contains($lower, 'opr/') || str_contains($lower, 'opera')) {
            $browser = 'Opera';
        }

        $os = 'Other';
        if (str_contains($lower, 'windows')) {
            $os = 'Windows';
        } elseif (str_contains($lower, 'mac os') || str_contains($lower, 'macintosh')) {
            $os = 'macOS';
        } elseif (str_contains($lower, 'android')) {
            $os = 'Android';
        } elseif (str_contains($lower, 'iphone') || str_contains($lower, 'ipad') || str_contains($lower, 'ios')) {
            $os = 'iOS';
        } elseif (str_contains($lower, 'linux')) {
            $os = 'Linux';
        }

        return [$device, $browser, $os];
    }
}
