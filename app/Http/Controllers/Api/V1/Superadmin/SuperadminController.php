<?php

namespace App\Http\Controllers\Api\V1\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Blog;
use App\Models\Business;
use App\Models\BusinessClaim;
use App\Models\BusinessReport;
use App\Models\BusinessStory;
use App\Models\Category;
use App\Models\Faq;
use App\Models\Inquiry;
use App\Models\Menu;
use App\Models\Page;
use App\Models\PlatformRating;
use App\Models\Role;
use App\Models\SiteSetting;
use App\Models\SupportTicket;
use App\Models\User;
use App\Repositories\Contracts\BusinessRepositoryInterface;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use App\Repositories\Contracts\SupportTicketRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\SuperadminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @tags Superadmin
 */
class SuperadminController extends Controller
{
    public function __construct(
        protected SuperadminService $superadminService,
        protected BusinessRepositoryInterface $businessRepo,
        protected CategoryRepositoryInterface $categoryRepo,
        protected UserRepositoryInterface $userRepo,
        protected SupportTicketRepositoryInterface $ticketRepo,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');

        return response()->json([
            'data' => $this->superadminService->getModuleDashboardStats($module),
        ]);
    }

    // --- Businesses & Verification ---
    public function businesses(Request $request): JsonResponse
    {
        $filters = $request->only(['search', 'verification_status', 'category_id']);
        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return response()->json($this->businessRepo->paginateAdmin($filters, $perPage));
    }

    public function storeBusiness(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email'],
            'website' => ['nullable', 'string', 'max:255'],
            'full_address' => ['nullable', 'string', 'max:500'],
            'province_id' => ['nullable', 'integer'],
            'province_name' => ['nullable', 'string'],
            'district_id' => ['nullable', 'integer'],
            'district_name' => ['nullable', 'string'],
            'municipality_id' => ['nullable', 'integer'],
            'municipality_name' => ['nullable', 'string'],
            'verification_status' => ['nullable', 'in:pending,ongoing,verified,rejected'],
            'is_featured' => ['nullable', 'boolean'],
            'logo' => ['nullable'],
            'cover_image' => ['nullable'],
        ]);

        $logoPath = $request->file('logo') instanceof UploadedFile
            ? '/storage/' . $request->file('logo')->store('businesses/logos', 'public')
            : ($validated['logo'] ?? null);

        $coverPath = $request->file('cover_image') instanceof UploadedFile
            ? '/storage/' . $request->file('cover_image')->store('businesses/covers', 'public')
            : ($validated['cover_image'] ?? null);

        $status = $validated['verification_status'] ?? 'verified';

        $business = Business::create([
            'user_id' => $validated['user_id'] ?? null,
            'category_id' => $validated['category_id'] ?? null,
            'name' => $validated['name'],
            'slug' => Str::slug($validated['name']) . '-' . Str::lower(Str::random(5)),
            'description' => $validated['description'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'website' => $validated['website'] ?? null,
            'full_address' => $validated['full_address'] ?? null,
            'province_id' => $validated['province_id'] ?? null,
            'province_name' => $validated['province_name'] ?? null,
            'district_id' => $validated['district_id'] ?? null,
            'district_name' => $validated['district_name'] ?? null,
            'municipality_id' => $validated['municipality_id'] ?? null,
            'municipality_name' => $validated['municipality_name'] ?? null,
            'logo' => $logoPath,
            'cover_image' => $coverPath,
            'verification_status' => $status,
            'verified_at' => $status === 'verified' ? now() : null,
            'verified_by' => $status === 'verified' ? $request->user()->id : null,
            'is_claimed' => ! empty($validated['user_id']),
            'is_featured' => $validated['is_featured'] ?? false,
            'is_active' => true,
        ]);

        return response()->json([
            'message' => 'Business created.',
            'data' => $business->load('category'),
        ], 201);
    }

    public function updateVerification(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'verification_status' => ['required', 'in:pending,ongoing,verified,rejected'],
            'verification_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $business = $this->superadminService->updateBusinessVerification(
            $id,
            $request->user(),
            $validated['verification_status'],
            $validated['verification_notes'] ?? null
        );

        return response()->json([
            'message' => 'Business verification status updated.',
            'data' => $business,
        ]);
    }

    // --- Claims ---
    public function claims(Request $request): JsonResponse
    {
        $claims = BusinessClaim::with(['business:id,name,slug,full_address', 'user:id,name,email,phone'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()
            ->paginate(15);

        return response()->json($claims);
    }

    public function reviewClaim(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
        ]);

        $claim = $this->superadminService->reviewClaim($id, $request->user(), $validated['status']);

        return response()->json([
            'message' => 'Claim reviewed.',
            'data' => $claim,
        ]);
    }

    // --- Reports ---
    public function reports(Request $request): JsonResponse
    {
        $reports = BusinessReport::with(['business:id,name,slug', 'reporter:id,name,email'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()
            ->paginate(15);

        return response()->json($reports);
    }

    public function updateReport(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:pending,reviewed,resolved,dismissed'],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $report = BusinessReport::findOrFail($id);
        $report->update($validated);

        return response()->json([
            'message' => 'Report updated.',
            'data' => $report->fresh(['business:id,name', 'reporter:id,name']),
        ]);
    }

    // --- Categories (Module-scoped, reorderable, home visibility) ---
    public function categories(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');

        return response()->json([
            'data' => $this->categoryRepo->getByModule($module, false, false),
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module' => ['required', 'in:business,realstate,sharing,living'],
            'name' => ['required', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:120'],
            'image' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string'],
            'show_on_home' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $category = $this->superadminService->createCategory($validated);

        return response()->json([
            'message' => 'Category created.',
            'data' => $category,
        ], 201);
    }

    public function updateCategory(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:120'],
            'image' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string'],
            'show_on_home' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer'],
        ]);

        $category = $this->categoryRepo->update($id, $validated);

        return response()->json([
            'message' => 'Category updated.',
            'data' => $category,
        ]);
    }

    public function reorderCategories(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module' => ['required', 'in:business,realstate,sharing,living'],
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'exists:categories,id'],
        ]);

        $this->categoryRepo->reorder($validated['module'], $validated['ids']);

        return response()->json(['message' => 'Categories reordered.']);
    }

    public function deleteCategory(int $id): JsonResponse
    {
        $this->categoryRepo->delete($id);

        return response()->json(['message' => 'Category deleted.']);
    }

    // --- Menus (Header / Footer) ---
    public function menus(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');
        $menus = Menu::where('module', $module)
            ->orderBy('location')
            ->orderBy('sort_order')
            ->get();

        return response()->json(['data' => $menus]);
    }

    public function storeMenu(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module' => ['required', 'in:business,realstate,sharing,living'],
            'location' => ['required', 'in:navbar,footer'],
            'menu_type' => ['nullable', 'in:link,mega_categories,mega_locations'],
            'mega_item_ids' => ['nullable', 'array'],
            'title' => ['required', 'string', 'max:120'],
            'url' => ['nullable', 'string', 'max:500'],
            'target' => ['nullable', 'in:_self,_blank'],
            'parent_id' => ['nullable', 'integer', 'exists:menus,id'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['menu_type'] = $validated['menu_type'] ?? 'link';
        $validated['url'] = $validated['url'] ?? '#';

        $menu = Menu::create($validated);

        return response()->json(['message' => 'Menu item created.', 'data' => $menu], 201);
    }

    public function updateMenu(Request $request, int $id): JsonResponse
    {
        $menu = Menu::findOrFail($id);
        $validated = $request->validate([
            'location' => ['sometimes', 'in:navbar,footer'],
            'menu_type' => ['sometimes', 'in:link,mega_categories,mega_locations'],
            'mega_item_ids' => ['nullable', 'array'],
            'title' => ['sometimes', 'string', 'max:120'],
            'url' => ['sometimes', 'string', 'max:500'],
            'target' => ['sometimes', 'in:_self,_blank'],
            'sort_order' => ['sometimes', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $menu->update($validated);

        return response()->json(['message' => 'Menu item updated.', 'data' => $menu->fresh()]);
    }

    public function reorderMenus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'exists:menus,id'],
        ]);

        foreach ($validated['ids'] as $index => $menuId) {
            Menu::where('id', $menuId)->update(['sort_order' => $index + 1]);
        }

        return response()->json(['message' => 'Menus reordered.']);
    }

    public function deleteMenu(int $id): JsonResponse
    {
        Menu::findOrFail($id)->delete();

        return response()->json(['message' => 'Menu deleted.']);
    }

    // --- Custom Pages (Rich Text) ---
    public function pages(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');

        return response()->json(
            Page::where('module', $module)->latest()->paginate(15)
        );
    }

    public function storePage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module' => ['required', 'in:business,realstate,sharing,living'],
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'content' => ['required', 'string'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        $page = Page::create([
            ...$validated,
            'slug' => $validated['slug'] ?? Str::slug($validated['title']),
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['message' => 'Page created.', 'data' => $page], 201);
    }

    public function showPage(int $id): JsonResponse
    {
        return response()->json(['data' => Page::findOrFail($id)]);
    }

    public function updatePage(Request $request, int $id): JsonResponse
    {
        $page = Page::findOrFail($id);
        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255'],
            'content' => ['sometimes', 'string'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string'],
            'is_published' => ['sometimes', 'boolean'],
        ]);

        $page->update($validated);

        return response()->json(['message' => 'Page updated.', 'data' => $page->fresh()]);
    }

    public function deletePage(int $id): JsonResponse
    {
        Page::findOrFail($id)->delete();

        return response()->json(['message' => 'Page deleted.']);
    }

    // --- Blogs ---
    public function blogs(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');

        return response()->json(
            Blog::with('author:id,name')->where('module', $module)->orderBy('sort_order')->latest()->paginate(15)
        );
    }

    public function reorderBlogs(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'exists:blogs,id'],
        ]);

        foreach ($validated['ids'] as $index => $blogId) {
            Blog::where('id', $blogId)->update(['sort_order' => $index + 1]);
        }

        return response()->json(['message' => 'Blogs reordered.']);
    }

    public function storeBlog(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module' => ['required', 'in:business,realstate,sharing,living'],
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'excerpt' => ['nullable', 'string'],
            'content' => ['required', 'string'],
            'featured_image' => ['nullable'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        $coverPath = $request->file('featured_image') instanceof UploadedFile
            ? '/storage/' . $request->file('featured_image')->store('blogs/covers', 'public')
            : ($validated['featured_image'] ?? null);

        $blog = Blog::create([
            ...$validated,
            'featured_image' => $coverPath,
            'slug' => $validated['slug'] ?? Str::slug($validated['title']) . '-' . Str::lower(Str::random(4)),
            'author_id' => $request->user()->id,
            'published_at' => ($validated['is_published'] ?? true) ? now() : null,
        ]);

        return response()->json(['message' => 'Blog created.', 'data' => $blog], 201);
    }

    public function showBlog(int $id): JsonResponse
    {
        return response()->json(['data' => Blog::with('author:id,name')->findOrFail($id)]);
    }

    public function updateBlog(Request $request, int $id): JsonResponse
    {
        $blog = Blog::findOrFail($id);
        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'excerpt' => ['nullable', 'string'],
            'content' => ['sometimes', 'string'],
            'featured_image' => ['nullable'],
            'remove_featured_image' => ['nullable'],
            'is_published' => ['sometimes', 'boolean'],
        ]);

        if (! empty($validated['remove_featured_image'])) {
            $validated['featured_image'] = null;
        } elseif ($request->file('featured_image') instanceof UploadedFile) {
            $validated['featured_image'] = '/storage/' . $request->file('featured_image')->store('blogs/covers', 'public');
        }
        unset($validated['remove_featured_image']);

        $blog->update($validated);

        return response()->json(['message' => 'Blog updated.', 'data' => $blog->fresh()]);
    }

    public function deleteBlog(int $id): JsonResponse
    {
        Blog::findOrFail($id)->delete();

        return response()->json(['message' => 'Blog deleted.']);
    }

    // --- Support Tickets ---
    public function supportTickets(Request $request): JsonResponse
    {
        $filters = $request->only(['module', 'status', 'search']);

        return response()->json($this->ticketRepo->paginateAdmin($filters));
    }

    public function updateTicketStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:open,in_progress,resolved,closed'],
        ]);

        $ticket = SupportTicket::findOrFail($id);
        $ticket->update(['status' => $validated['status']]);

        return response()->json(['message' => 'Ticket status updated.', 'data' => $ticket->fresh()]);
    }

    // --- Internal RBAC: Permissions, Roles & Users ---
    public function permissions(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->superadminService->getAllPermissions($request->query('module')),
        ]);
    }

    public function roles(Request $request): JsonResponse
    {
        $roles = Role::with('permissions')
            ->when($request->query('module'), fn ($q, $m) => $q->whereIn('module', ['all', $m]))
            ->get();

        return response()->json(['data' => $roles]);
    }

    public function storeRole(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['nullable', 'string', 'max:100', 'unique:roles,slug'],
            'module' => ['nullable', 'in:all,business,realstate,sharing,living'],
            'description' => ['nullable', 'string'],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $role = $this->superadminService->createOrUpdateRole($validated);

        return response()->json(['message' => 'Role created.', 'data' => $role], 201);
    }

    public function updateRole(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'module' => ['nullable', 'in:all,business,realstate,sharing,living'],
            'description' => ['nullable', 'string'],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $role = $this->superadminService->createOrUpdateRole($validated, $id);

        return response()->json(['message' => 'Role updated.', 'data' => $role]);
    }

    public function deleteRole(int $id): JsonResponse
    {
        $role = Role::findOrFail($id);
        if ($role->is_system) {
            return response()->json(['message' => 'System roles cannot be deleted.'], 422);
        }
        $role->delete();

        return response()->json(['message' => 'Role deleted.']);
    }

    public function users(Request $request): JsonResponse
    {
        $filters = $request->only(['search', 'role', 'is_active']);
        $group = $request->query('user_group');

        if ($group === 'internal') {
            $users = User::with('roles')
                ->whereIn('role', ['superadmin', 'staff'])
                ->when($filters['search'] ?? null, function ($q, $s) {
                    $q->where(fn ($sub) => $sub->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%"));
                })
                ->latest()
                ->paginate(15);

            return response()->json($users);
        }

        if ($group === 'external') {
            $module = $request->query('module', 'business');
            $allowedRoles = match ($module) {
                'realstate' => ['agency', 'builder', 'developer', 'agent'],
                'business' => ['business', 'user'],
                default => ['user'],
            };

            $users = User::with('roles')
                ->whereIn('role', $allowedRoles)
                ->when($filters['search'] ?? null, function ($q, $s) {
                    $q->where(fn ($sub) => $sub->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%"));
                })
                ->when($filters['role'] ?? null, fn ($q, $r) => $q->where('role', $r))
                ->latest()
                ->paginate(15);

            return response()->json($users);
        }

        return response()->json($this->userRepo->paginateWithFilters($filters));
    }

    public function storeUser(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'in:user,business,staff,superadmin'],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => $validated['password'],
            'role' => $validated['role'],
            'email_verified_at' => now(),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        if (! empty($validated['role_ids'])) {
            $user->roles()->sync($validated['role_ids']);
        }

        return response()->json(['message' => 'User created.', 'data' => $user->load('roles')], 201);
    }

    public function updateUser(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'role' => ['sometimes', 'in:user,business,staff,superadmin,agency,builder,developer,agent'],
            'is_active' => ['sometimes', 'boolean'],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        $user->update($validated);
        if (isset($validated['role_ids'])) {
            $user->roles()->sync($validated['role_ids']);
        }

        return response()->json(['message' => 'User updated.', 'data' => $user->fresh('roles')]);
    }

    public function updateUserPassword(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8'],
        ]);

        $user->update(['password' => $validated['password']]);

        return response()->json(['message' => 'Password updated successfully.']);
    }

    public function deleteUser(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'You cannot delete your own active account.'], 422);
        }

        // Revoke active tokens and soft-delete so all data created/modified by this user is preserved.
        $user->tokens()->delete();
        $user->update(['is_active' => false]);
        $user->delete();

        return response()->json([
            'message' => 'User deleted. All data added or modified by this user has been preserved.',
        ]);
    }

    public function createBusinessAccount(Request $request): JsonResponse
    {
        $validated = $request->validate([
            // Owner account details
            'owner_name' => ['required', 'string', 'max:255'],
            'owner_email' => ['required', 'email', 'unique:users,email'],
            'owner_phone' => ['required', 'string', 'max:30', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:8'],
            'mark_verified' => ['nullable', 'boolean'],
            // Business details
            'business_name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'description' => ['nullable', 'string'],
            'business_phone' => ['nullable', 'string', 'max:30'],
            'business_email' => ['nullable', 'email'],
            'website' => ['nullable', 'string', 'max:255'],
            'full_address' => ['required', 'string', 'max:500'],
            'province_id' => ['nullable', 'integer'],
            'province_name' => ['nullable', 'string'],
            'district_id' => ['nullable', 'integer'],
            'district_name' => ['nullable', 'string'],
            'municipality_id' => ['nullable', 'integer'],
            'municipality_name' => ['nullable', 'string'],
            'pan_vat_number' => ['nullable', 'string', 'max:100'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'verification_status' => ['nullable', 'in:pending,ongoing,verified,rejected'],
            'is_featured' => ['nullable', 'boolean'],
            'logo' => ['nullable'],
            'cover_image' => ['nullable'],
        ]);

        $logoPath = $request->file('logo') instanceof UploadedFile
            ? '/storage/' . $request->file('logo')->store('businesses/logos', 'public')
            : ($validated['logo'] ?? null);

        $coverPath = $request->file('cover_image') instanceof UploadedFile
            ? '/storage/' . $request->file('cover_image')->store('businesses/covers', 'public')
            : ($validated['cover_image'] ?? null);

        $result = DB::transaction(function () use ($validated, $logoPath, $coverPath, $request) {
            $markVerified = $validated['mark_verified'] ?? true;

            $user = User::create([
                'name' => $validated['owner_name'],
                'email' => $validated['owner_email'],
                'phone' => $validated['owner_phone'],
                'password' => $validated['password'],
                'role' => 'business',
                'email_verified_at' => $markVerified ? now() : null,
                'phone_verified_at' => $markVerified ? now() : null,
                'is_active' => true,
            ]);

            $status = $validated['verification_status'] ?? 'verified';

            $business = Business::create([
                'user_id' => $user->id,
                'category_id' => $validated['category_id'] ?? null,
                'name' => $validated['business_name'],
                'slug' => Str::slug($validated['business_name']) . '-' . Str::lower(Str::random(5)),
                'description' => $validated['description'] ?? null,
                'phone' => $validated['business_phone'] ?? $validated['owner_phone'],
                'email' => $validated['business_email'] ?? $validated['owner_email'],
                'website' => $validated['website'] ?? null,
                'full_address' => $validated['full_address'],
                'province_id' => $validated['province_id'] ?? null,
                'province_name' => $validated['province_name'] ?? null,
                'district_id' => $validated['district_id'] ?? null,
                'district_name' => $validated['district_name'] ?? null,
                'municipality_id' => $validated['municipality_id'] ?? null,
                'municipality_name' => $validated['municipality_name'] ?? null,
                'pan_vat_number' => $validated['pan_vat_number'] ?? null,
                'registration_number' => $validated['registration_number'] ?? null,
                'logo' => $logoPath,
                'cover_image' => $coverPath,
                'verification_status' => $status,
                'verified_at' => $status === 'verified' ? now() : null,
                'verified_by' => $status === 'verified' ? $request->user()->id : null,
                'is_claimed' => true,
                'is_featured' => $validated['is_featured'] ?? false,
                'is_active' => true,
            ]);

            return ['user' => $user, 'business' => $business];
        });

        return response()->json([
            'message' => 'Business account and listing created successfully.',
            'data' => $result,
        ], 201);
    }

    // --- FAQs (Reorderable) ---
    public function faqs(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');
        $faqs = Faq::where('module', $module)->orderBy('sort_order')->orderBy('id')->get();

        return response()->json(['data' => $faqs]);
    }

    public function storeFaq(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module' => ['required', 'in:business,realstate,sharing,living'],
            'question' => ['required', 'string', 'max:500'],
            'answer' => ['required', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $faq = Faq::create([
            ...$validated,
            'sort_order' => Faq::where('module', $validated['module'])->count() + 1,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json(['message' => 'FAQ created.', 'data' => $faq], 201);
    }

    public function updateFaq(Request $request, int $id): JsonResponse
    {
        $faq = Faq::findOrFail($id);
        $validated = $request->validate([
            'question' => ['sometimes', 'string', 'max:500'],
            'answer' => ['sometimes', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $faq->update($validated);

        return response()->json(['message' => 'FAQ updated.', 'data' => $faq->fresh()]);
    }

    public function reorderFaqs(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'exists:faqs,id'],
        ]);

        foreach ($validated['ids'] as $index => $faqId) {
            Faq::where('id', $faqId)->update(['sort_order' => $index + 1]);
        }

        return response()->json(['message' => 'FAQs reordered.']);
    }

    public function deleteFaq(int $id): JsonResponse
    {
        Faq::findOrFail($id)->delete();

        return response()->json(['message' => 'FAQ deleted.']);
    }

    // --- Inquiries (Contact Us) ---
    public function inquiries(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');

        return response()->json(
            Inquiry::where('module', $module)
                ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                ->when($request->query('search'), function ($q, $s) {
                    $q->where(fn ($sub) => $sub->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('subject', 'like', "%{$s}%"));
                })
                ->latest()
                ->paginate(15)
        );
    }

    public function updateInquiry(Request $request, int $id): JsonResponse
    {
        $inquiry = Inquiry::findOrFail($id);
        $validated = $request->validate([
            'status' => ['required', 'in:new,read,replied,archived'],
            'admin_notes' => ['nullable', 'string'],
        ]);
        $inquiry->update($validated);

        return response()->json(['message' => 'Inquiry updated.', 'data' => $inquiry->fresh()]);
    }

    // --- Platform Ratings ---
    public function ratings(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');

        return response()->json(
            PlatformRating::with('user:id,name,email')
                ->where('module', $module)
                ->latest()
                ->paginate(15)
        );
    }

    public function updateRating(Request $request, int $id): JsonResponse
    {
        $rating = PlatformRating::findOrFail($id);
        $validated = $request->validate([
            'is_visible' => ['required', 'boolean'],
        ]);
        $rating->update($validated);

        return response()->json(['message' => 'Rating visibility updated.', 'data' => $rating->fresh()]);
    }

    public function deleteRating(int $id): JsonResponse
    {
        PlatformRating::findOrFail($id)->delete();

        return response()->json(['message' => 'Rating deleted.']);
    }

    // --- Stories / Reels (Managed by Superadmin) ---
    public function stories(): JsonResponse
    {
        return response()->json(
            BusinessStory::with('business:id,name,slug')->latest()->paginate(15)
        );
    }

    public function storeStory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'business_id' => ['nullable', 'integer', 'exists:businesses,id'],
            'title' => ['nullable', 'string', 'max:255'],
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/webm,video/quicktime', 'max:51200'],
            'video_url' => ['nullable', 'string', 'max:500'],
        ]);

        $videoPath = $request->file('video') instanceof UploadedFile
            ? '/storage/' . $request->file('video')->store('businesses/stories', 'public')
            : ($validated['video_url'] ?? '');

        $story = BusinessStory::create([
            'business_id' => $validated['business_id'] ?? null,
            'user_id' => $request->user()->id,
            'title' => $validated['title'] ?? null,
            'video_url' => $videoPath,
            'is_active' => true,
            'expires_at' => now()->addDays(7),
        ]);

        return response()->json(['message' => 'Story published.', 'data' => $story], 201);
    }

    public function showStory(int $id): JsonResponse
    {
        return response()->json([
            'data' => BusinessStory::with('business:id,name,slug')->findOrFail($id),
        ]);
    }

    public function updateStory(Request $request, int $id): JsonResponse
    {
        $story = BusinessStory::findOrFail($id);
        $validated = $request->validate([
            'business_id' => ['nullable', 'integer', 'exists:businesses,id'],
            'title' => ['nullable', 'string', 'max:255'],
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/webm,video/quicktime', 'max:51200'],
            'video_url' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($request->file('video') instanceof UploadedFile) {
            $validated['video_url'] = '/storage/' . $request->file('video')->store('businesses/stories', 'public');
        }
        unset($validated['video']);

        $story->update($validated);

        return response()->json(['message' => 'Story updated.', 'data' => $story->fresh('business:id,name,slug')]);
    }

    public function deleteStory(int $id): JsonResponse
    {
        BusinessStory::findOrFail($id)->delete();

        return response()->json(['message' => 'Story deleted.']);
    }

    // --- Site Settings (Hero, Logo, Socials, Address) ---
    public function settings(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');

        return response()->json([
            'data' => SiteSetting::where('module', $module)->pluck('value', 'key'),
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $module = $request->input('module', 'business');
        $fields = [
            'site_name',
            'hero_title',
            'hero_subtitle',
            'hero_badge',
            'address',
            'phone',
            'email',
            'facebook_url',
            'instagram_url',
            'twitter_url',
            'linkedin_url',
            'youtube_url',
            'hero_image',
            'hero_video',
            'hero_media_type',
            'site_logo',
            'site_favicon',
        ];

        foreach ($fields as $key) {
            if ($request->file($key) instanceof UploadedFile) {
                $path = '/storage/' . $request->file($key)->store("settings/{$module}", 'public');
                SiteSetting::updateOrCreate(['module' => $module, 'key' => $key], ['value' => $path]);
            } elseif ($request->has($key)) {
                SiteSetting::updateOrCreate(['module' => $module, 'key' => $key], ['value' => $request->input($key)]);
            }
        }

        return response()->json([
            'message' => 'Settings saved successfully.',
            'data' => SiteSetting::where('module', $module)->pluck('value', 'key'),
        ]);
    }
}
