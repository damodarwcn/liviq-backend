<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Models\SiteSetting;
use Illuminate\Database\Seeder;

class RealstateFooterSeeder extends Seeder
{
    public function run(): void
    {
        $footerMenus = [
            ['title' => 'All Properties', 'url' => '/properties', 'sort_order' => 1],
            ['title' => 'Real Estate Agencies', 'url' => '/partners?type=agency', 'sort_order' => 2],
            ['title' => 'Builders', 'url' => '/partners?type=builder', 'sort_order' => 3],
            ['title' => 'Developers', 'url' => '/partners?type=developer', 'sort_order' => 4],
            ['title' => 'Real Estate Blogs', 'url' => '/blogs', 'sort_order' => 5],
            ['title' => 'FAQs', 'url' => '/faqs', 'sort_order' => 6],
        ];

        foreach ($footerMenus as $menu) {
            Menu::firstOrCreate(
                [
                    'module' => 'realstate',
                    'location' => 'footer',
                    'title' => $menu['title'],
                ],
                [
                    ...$menu,
                    'module' => 'realstate',
                    'location' => 'footer',
                    'menu_type' => 'link',
                    'is_active' => true,
                ]
            );
        }

        $settings = [
            'site_name' => 'Liviq Real Estate',
            'footer_about' => 'Discover verified homes, commercial buildings, apartments, and land across Nepal from licensed agencies, builders, and developers.',
            'address' => 'Kathmandu, Nepal',
            'phone' => '+977-1-5900000',
            'email' => 'realestate@liviq.com',
            'facebook_url' => 'https://facebook.com',
            'instagram_url' => 'https://instagram.com',
            'linkedin_url' => 'https://linkedin.com',
        ];

        foreach ($settings as $key => $value) {
            SiteSetting::firstOrCreate(
                ['module' => 'realstate', 'key' => $key],
                ['value' => $value]
            );
        }
    }
}
