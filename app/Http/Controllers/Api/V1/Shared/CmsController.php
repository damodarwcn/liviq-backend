<?php

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Controller;
use App\Models\Blog;
use App\Models\BusinessStory;
use App\Models\Faq;
use App\Models\Inquiry;
use App\Models\Menu;
use App\Models\Page;
use App\Models\PlatformRating;
use App\Models\SiteSetting;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Shared - Public CMS & Home
 */
class CmsController extends Controller
{
    public function __construct(protected CategoryRepositoryInterface $categoryRepo) {}

    public function categories(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');
        $homeOnly = $request->boolean('home_only', false);

        return response()->json([
            'data' => $this->categoryRepo->getByModule($module, true, $homeOnly),
        ]);
    }

    public function menus(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');
        $location = $request->query('location');

        $menus = Menu::query()
            ->with('children')
            ->where('module', $module)
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->when($location, fn ($q) => $q->where('location', $location))
            ->orderBy('sort_order')
            ->get();

        return response()->json(['data' => $menus]);
    }

    public function pages(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');
        $pages = Page::query()
            ->where('module', $module)
            ->where('is_published', true)
            ->get(['id', 'title', 'slug', 'meta_title', 'meta_description', 'created_at']);

        return response()->json(['data' => $pages]);
    }

    public function pageBySlug(Request $request, string $slug): JsonResponse
    {
        $module = $request->query('module', 'business');
        $page = Page::query()
            ->where('module', $module)
            ->where('slug', $slug)
            ->where('is_published', true)
            ->firstOrFail();

        return response()->json(['data' => $page]);
    }

    public function blogs(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');
        $perPage = min(max($request->integer('per_page', 10), 1), 50);

        $blogs = Blog::query()
            ->with('author:id,name,avatar')
            ->where('module', $module)
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->latest('published_at')
            ->paginate($perPage);

        return response()->json($blogs);
    }

    public function blogBySlug(Request $request, string $slug): JsonResponse
    {
        $module = $request->query('module', 'business');
        $blog = Blog::query()
            ->with('author:id,name,avatar')
            ->where('module', $module)
            ->where('slug', $slug)
            ->where('is_published', true)
            ->firstOrFail();

        return response()->json(['data' => $blog]);
    }

    public function stories(): JsonResponse
    {
        $stories = BusinessStory::query()
            ->with('business:id,name,slug,logo')
            ->where('is_active', true)
            ->latest()
            ->limit(20)
            ->get();

        return response()->json(['data' => $stories]);
    }

    public function faqs(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');
        $faqs = Faq::query()
            ->where('module', $module)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $faqs]);
    }

    public function submitInquiry(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:3000'],
        ]);

        $inquiry = Inquiry::create([
            'module' => $validated['module'] ?? 'business',
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'subject' => $validated['subject'],
            'message' => $validated['message'],
            'status' => 'new',
        ]);

        return response()->json([
            'message' => 'Thank you! Your inquiry has been sent.',
            'data' => $inquiry,
        ], 201);
    }

    public function ratings(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');
        $ratings = PlatformRating::query()
            ->with('user:id,name,avatar')
            ->where('module', $module)
            ->where('is_visible', true)
            ->latest()
            ->paginate(12);

        return response()->json($ratings);
    }

    public function submitRating(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module' => ['nullable', 'string', 'max:30'],
            'reviewer_name' => ['nullable', 'string', 'max:120'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1500'],
        ]);

        $rating = PlatformRating::create([
            'module' => $validated['module'] ?? 'business',
            'user_id' => $request->user()?->id,
            'reviewer_name' => $validated['reviewer_name'] ?? $request->user()?->name ?? 'Guest User',
            'rating' => $validated['rating'],
            'comment' => $validated['comment'] ?? null,
            'is_visible' => true,
        ]);

        return response()->json([
            'message' => 'Thank you for rating Liviq!',
            'data' => $rating,
        ], 201);
    }

    public function settings(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');
        $rows = SiteSetting::where('module', $module)->pluck('value', 'key');

        return response()->json(['data' => $rows]);
    }
}
