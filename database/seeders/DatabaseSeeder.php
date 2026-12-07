<?php

namespace Database\Seeders;

use App\Models\Blog;
use App\Models\Business;
use App\Models\BusinessNotificationSetting;
use App\Models\BusinessService as BusinessServiceModel;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Page;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Permissions
        $permissionsData = [
            ['name' => 'View Business Dashboard', 'slug' => 'business.dashboard.view', 'module' => 'business', 'group' => 'Business'],
            ['name' => 'Verify Businesses', 'slug' => 'business.verify', 'module' => 'business', 'group' => 'Business'],
            ['name' => 'Manage Business Claims', 'slug' => 'business.claims.manage', 'module' => 'business', 'group' => 'Business'],
            ['name' => 'Manage Business Reports', 'slug' => 'business.reports.manage', 'module' => 'business', 'group' => 'Business'],
            ['name' => 'Manage Categories', 'slug' => 'categories.manage', 'module' => 'all', 'group' => 'CMS'],
            ['name' => 'Manage Menus & Pages', 'slug' => 'cms.manage', 'module' => 'all', 'group' => 'CMS'],
            ['name' => 'Manage Blogs', 'slug' => 'blogs.manage', 'module' => 'all', 'group' => 'CMS'],
            ['name' => 'Manage Support Tickets', 'slug' => 'support.manage', 'module' => 'all', 'group' => 'Support'],
            ['name' => 'Manage Users', 'slug' => 'users.manage', 'module' => 'all', 'group' => 'RBAC'],
            ['name' => 'Manage Roles & Permissions', 'slug' => 'roles.manage', 'module' => 'all', 'group' => 'RBAC'],
        ];

        $permissionIds = [];
        foreach ($permissionsData as $perm) {
            $p = Permission::firstOrCreate(['slug' => $perm['slug']], $perm);
            $permissionIds[] = $p->id;
        }

        // 2. Roles
        $superadminRole = Role::firstOrCreate(
            ['slug' => 'superadmin'],
            ['name' => 'Super Admin', 'module' => 'all', 'description' => 'Full platform access', 'is_system' => true]
        );
        $superadminRole->permissions()->sync($permissionIds);

        $businessModeratorRole = Role::firstOrCreate(
            ['slug' => 'business-moderator'],
            ['name' => 'Business Moderator', 'module' => 'business', 'description' => 'Verify businesses and manage reports', 'is_system' => false]
        );
        $businessModeratorRole->permissions()->sync(
            Permission::whereIn('slug', ['business.dashboard.view', 'business.verify', 'business.claims.manage', 'business.reports.manage'])->pluck('id')
        );

        // 3. Users
        $admin = User::firstOrCreate(
            ['email' => 'admin@liviq.com'],
            [
                'name' => 'Liviq Superadmin',
                'phone' => '9800000001',
                'password' => 'password',
                'role' => 'superadmin',
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'is_active' => true,
            ]
        );
        $admin->roles()->sync([$superadminRole->id]);

        $owner = User::firstOrCreate(
            ['email' => 'owner@liviq.com'],
            [
                'name' => 'Himalayan Coffee Owner',
                'phone' => '9800000002',
                'password' => 'password',
                'role' => 'business',
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'is_active' => true,
            ]
        );
        BusinessNotificationSetting::firstOrCreate(['user_id' => $owner->id]);

        User::firstOrCreate(
            ['email' => 'user@liviq.com'],
            [
                'name' => 'Aarav Sharma',
                'phone' => '9800000003',
                'password' => 'password',
                'role' => 'user',
                'email_verified_at' => now(),
                'is_active' => true,
            ]
        );

        // 4. Business Categories
        $categories = [
            ['name' => 'Restaurants & Cafes', 'icon' => 'Utensils', 'sort_order' => 1],
            ['name' => 'Hotels & Resorts', 'icon' => 'Hotel', 'sort_order' => 2],
            ['name' => 'Health & Clinics', 'icon' => 'Stethoscope', 'sort_order' => 3],
            ['name' => 'Beauty & Salon', 'icon' => 'Scissors', 'sort_order' => 4],
            ['name' => 'IT & Software', 'icon' => 'Laptop', 'sort_order' => 5],
            ['name' => 'Education & Training', 'icon' => 'GraduationCap', 'sort_order' => 6],
            ['name' => 'Automobile & Repair', 'icon' => 'Car', 'sort_order' => 7],
            ['name' => 'Fitness & Wellness', 'icon' => 'Dumbbell', 'sort_order' => 8],
        ];

        $firstCategory = null;
        foreach ($categories as $cat) {
            $created = Category::firstOrCreate(
                ['module' => 'business', 'slug' => Str::slug($cat['name'])],
                [
                    'name' => $cat['name'],
                    'icon' => $cat['icon'],
                    'sort_order' => $cat['sort_order'],
                    'show_on_home' => true,
                    'is_active' => true,
                ]
            );
            $firstCategory ??= $created;
        }

        // 5. Sample Businesses
        $verifiedBusiness = Business::firstOrCreate(
            ['slug' => 'himalayan-java-thamel'],
            [
                'user_id' => $owner->id,
                'category_id' => $firstCategory->id,
                'name' => 'Himalayan Java & Bakery',
                'description' => 'Specialty Nepali Arabica coffee, artisan bakery, and co-working space in the heart of Thamel.',
                'phone' => '01-4412345',
                'email' => 'hello@himalayanjava.example',
                'province_id' => 3,
                'province_name' => 'Bagmati Province',
                'district_id' => 27,
                'district_name' => 'Kathmandu',
                'municipality_name' => 'Kathmandu Metropolitan City',
                'ward' => '26',
                'street_address' => 'Thamel Marg',
                'full_address' => 'Thamel Marg, Ward 26, Kathmandu Metropolitan City, Bagmati Province',
                'source' => 'manual',
                'is_claimed' => true,
                'verification_status' => 'verified',
                'verified_at' => now(),
                'verified_by' => $admin->id,
                'pan_vat_number' => '601234567',
                'registration_number' => 'REG-KTM-2026-01',
                'is_featured' => true,
                'is_active' => true,
            ]
        );

        BusinessServiceModel::firstOrCreate(
            ['business_id' => $verifiedBusiness->id, 'slug' => 'espresso-tasting-session'],
            [
                'name' => 'Specialty Coffee Tasting',
                'description' => 'Guided 45-minute Nepali single-origin coffee cupping & tasting.',
                'price' => 850,
                'price_unit' => 'NPR',
                'duration_minutes' => 45,
                'is_active' => true,
                'sort_order' => 1,
            ]
        );

        Business::firstOrCreate(
            ['slug' => 'pokhara-lakeside-spa'],
            [
                'user_id' => null,
                'category_id' => $firstCategory->id,
                'name' => 'Lakeside Serenity Spa (Unclaimed)',
                'description' => 'Imported from Places API. Claim this business if you are the owner.',
                'full_address' => 'Lakeside Road, Pokhara Metropolitan City, Gandaki Province',
                'place_id' => 'ChIJ_sample_unclaimed_001',
                'source' => 'places_api',
                'is_claimed' => false,
                'verification_status' => 'pending',
                'is_active' => true,
            ]
        );

        // 6. Menus (Navbar & Footer)
        $navMenus = [
            ['location' => 'navbar', 'title' => 'Explore Businesses', 'url' => '/#businesses', 'sort_order' => 1],
            ['location' => 'navbar', 'title' => 'Categories', 'url' => '/#categories', 'sort_order' => 2],
            ['location' => 'navbar', 'title' => 'Stories', 'url' => '/#stories', 'sort_order' => 3],
            ['location' => 'navbar', 'title' => 'Blogs', 'url' => '/#blogs', 'sort_order' => 4],
            ['location' => 'footer', 'title' => 'About Liviq', 'url' => '/pages/about-liviq', 'sort_order' => 1],
            ['location' => 'footer', 'title' => 'Terms of Service', 'url' => '/pages/terms', 'sort_order' => 2],
            ['location' => 'footer', 'title' => 'Privacy Policy', 'url' => '/pages/privacy', 'sort_order' => 3],
        ];

        foreach ($navMenus as $menu) {
            Menu::firstOrCreate(
                ['module' => 'business', 'location' => $menu['location'], 'title' => $menu['title']],
                [...$menu, 'module' => 'business', 'is_active' => true]
            );
        }

        // 7. Sample Pages & Blogs
        Page::firstOrCreate(
            ['module' => 'business', 'slug' => 'about-liviq'],
            [
                'title' => 'About Liviq Business',
                'content' => '<h2>Connecting Verified Local Businesses Across Nepal</h2><p>Liviq helps customers discover verified local businesses, book appointments, and read trusted reviews.</p>',
                'is_published' => true,
                'created_by' => $admin->id,
            ]
        );

        Blog::firstOrCreate(
            ['module' => 'business', 'slug' => 'how-to-verify-your-business-on-liviq'],
            [
                'title' => 'How to Verify Your Business on Liviq in 3 Simple Steps',
                'excerpt' => 'Complete your PAN/VAT and citizenship verification to unlock services, bookings, and verified badges.',
                'content' => '<p>Register your business, upload your PAN/VAT certificate and owner citizenship, and our Superadmin team will review it within 24 hours.</p>',
                'author_id' => $admin->id,
                'is_published' => true,
                'published_at' => now(),
            ]
        );

        $this->call(RealstateFooterSeeder::class);
    }
}
