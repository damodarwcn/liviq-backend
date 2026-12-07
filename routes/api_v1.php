<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Business\BusinessDashboardController;
use App\Http\Controllers\Api\V1\Business\PublicBusinessController;
use App\Http\Controllers\Api\V1\Realstate\RealstateDashboardController;
use App\Http\Controllers\Api\V1\Realstate\RealstatePublicController;
use App\Http\Controllers\Api\V1\Shared\AddressController;
use App\Http\Controllers\Api\V1\Shared\ChatbotController;
use App\Http\Controllers\Api\V1\Shared\CmsController;
use App\Http\Controllers\Api\V1\Shared\NotificationController;
use App\Http\Controllers\Api\V1\Shared\SupportTicketController;
use App\Http\Controllers\Api\V1\Superadmin\AnalyticsController;
use App\Http\Controllers\Api\V1\Superadmin\GooglePlacesController;
use App\Http\Controllers\Api\V1\Superadmin\NotificationManagementController;
use App\Http\Controllers\Api\V1\Superadmin\RealstateSuperadminController;
use App\Http\Controllers\Api\V1\Superadmin\SuperadminController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API V1 Routes - Shared Auth, Shared CMS/Addresses, Business & Superadmin
|--------------------------------------------------------------------------
*/

// Shared Auth (Public)
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/google/redirect', [AuthController::class, 'googleRedirect']);
    Route::post('/google/callback', [AuthController::class, 'googleCallback']);
    Route::post('/google', [AuthController::class, 'googleAuth']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/verify-email', [AuthController::class, 'verifyEmail']);
        Route::post('/verify-phone', [AuthController::class, 'verifyPhone']);
        Route::post('/resend-otp', [AuthController::class, 'resendOtp']);
        Route::post('/realstate-onboarding', [AuthController::class, 'completeRealstateOnboarding']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

// Shared Public Endpoints (Addresses, CMS, Categories, Menus, Pages, Blogs, Stories)
Route::prefix('shared')->group(function () {
    Route::get('/addresses/provinces', [AddressController::class, 'provinces']);
    Route::get('/addresses/districts', [AddressController::class, 'districts']);
    Route::get('/addresses/local-bodies', [AddressController::class, 'localBodies']);
    Route::get('/addresses/suggest', [AddressController::class, 'suggest']);

    Route::get('/categories', [CmsController::class, 'categories']);
    Route::get('/menus', [CmsController::class, 'menus']);
    Route::get('/pages', [CmsController::class, 'pages']);
    Route::get('/pages/{slug}', [CmsController::class, 'pageBySlug']);
    Route::get('/blogs', [CmsController::class, 'blogs']);
    Route::get('/blogs/{slug}', [CmsController::class, 'blogBySlug']);
    Route::get('/stories', [CmsController::class, 'stories']);
    Route::get('/faqs', [CmsController::class, 'faqs']);
    Route::post('/inquiries', [CmsController::class, 'submitInquiry']);
    Route::get('/ratings', [CmsController::class, 'ratings']);
    Route::post('/ratings', [CmsController::class, 'submitRating']);
    Route::get('/settings', [CmsController::class, 'settings']);
    Route::post('/analytics/track', [AnalyticsController::class, 'track']);
    Route::post('/chatbot', [ChatbotController::class, 'ask']);
});

// Authenticated Shared Endpoints (Notifications & Support Tickets)
Route::middleware('auth:sanctum')->prefix('shared')->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);

    Route::get('/support-tickets', [SupportTicketController::class, 'index']);
    Route::post('/support-tickets', [SupportTicketController::class, 'store']);
    Route::post('/support-tickets/{id}/reply', [SupportTicketController::class, 'reply']);
});

// Public Business Endpoints
Route::prefix('businesses')->group(function () {
    Route::get('/', [PublicBusinessController::class, 'index']);
    Route::get('/places/search', [PublicBusinessController::class, 'searchPlaces']);
    Route::get('/{slug}', [PublicBusinessController::class, 'show']);

    Route::post('/{id}/appointments', [PublicBusinessController::class, 'bookAppointment']);
    Route::post('/{id}/report', [PublicBusinessController::class, 'report']);
    Route::post('/{id}/claim', [PublicBusinessController::class, 'claim']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/{id}/reviews', [PublicBusinessController::class, 'submitReview']);
    });
});

// Business Owner Dashboard Endpoints
Route::middleware(['auth:sanctum', 'role:business,superadmin'])->prefix('business/dashboard')->group(function () {
    Route::get('/businesses', [BusinessDashboardController::class, 'myBusinesses']);
    Route::post('/businesses', [BusinessDashboardController::class, 'storeBusiness']);
    Route::post('/businesses/{id}/complete-profile', [BusinessDashboardController::class, 'completeProfile']);
    Route::patch('/businesses/{id}/controls', [BusinessDashboardController::class, 'toggleControls']);

    Route::post('/businesses/{id}/services', [BusinessDashboardController::class, 'addService']);
    Route::delete('/businesses/{id}/services/{serviceId}', [BusinessDashboardController::class, 'deleteService']);

    Route::post('/businesses/{id}/stories', [BusinessDashboardController::class, 'addStory']);
    Route::delete('/businesses/{id}/stories/{storyId}', [BusinessDashboardController::class, 'deleteStory']);

    Route::get('/reviews', [BusinessDashboardController::class, 'reviews']);
    Route::patch('/reviews/{reviewId}', [BusinessDashboardController::class, 'replyReview']);

    Route::get('/appointments', [BusinessDashboardController::class, 'appointments']);
    Route::patch('/appointments/{appointmentId}/status', [BusinessDashboardController::class, 'updateAppointmentStatus']);

    Route::get('/notification-settings', [BusinessDashboardController::class, 'getNotificationSettings']);
    Route::put('/notification-settings', [BusinessDashboardController::class, 'updateNotificationSettings']);
});

// Superadmin Panel Endpoints (Module-isolated)
Route::middleware(['auth:sanctum', 'role:superadmin,staff'])->prefix('superadmin')->group(function () {
    Route::get('/dashboard', [SuperadminController::class, 'dashboard']);

    Route::get('/businesses', [SuperadminController::class, 'businesses']);
    Route::post('/businesses', [SuperadminController::class, 'storeBusiness']);
    Route::patch('/businesses/{id}/verification', [SuperadminController::class, 'updateVerification']);
    Route::get('/places/search', [GooglePlacesController::class, 'search']);
    Route::post('/places/import', [GooglePlacesController::class, 'import']);

    Route::get('/claims', [SuperadminController::class, 'claims']);
    Route::patch('/claims/{id}/review', [SuperadminController::class, 'reviewClaim']);

    Route::get('/reports', [SuperadminController::class, 'reports']);
    Route::patch('/reports/{id}', [SuperadminController::class, 'updateReport']);

    Route::get('/categories', [SuperadminController::class, 'categories']);
    Route::post('/categories', [SuperadminController::class, 'storeCategory']);
    Route::put('/categories/{id}', [SuperadminController::class, 'updateCategory']);
    Route::post('/categories/reorder', [SuperadminController::class, 'reorderCategories']);
    Route::delete('/categories/{id}', [SuperadminController::class, 'deleteCategory']);

    Route::get('/menus', [SuperadminController::class, 'menus']);
    Route::post('/menus', [SuperadminController::class, 'storeMenu']);
    Route::put('/menus/{id}', [SuperadminController::class, 'updateMenu']);
    Route::post('/menus/reorder', [SuperadminController::class, 'reorderMenus']);
    Route::delete('/menus/{id}', [SuperadminController::class, 'deleteMenu']);

    Route::get('/pages', [SuperadminController::class, 'pages']);
    Route::get('/pages/{id}', [SuperadminController::class, 'showPage']);
    Route::post('/pages', [SuperadminController::class, 'storePage']);
    Route::put('/pages/{id}', [SuperadminController::class, 'updatePage']);
    Route::delete('/pages/{id}', [SuperadminController::class, 'deletePage']);

    Route::get('/blogs', [SuperadminController::class, 'blogs']);
    Route::get('/blogs/{id}', [SuperadminController::class, 'showBlog']);
    Route::post('/blogs', [SuperadminController::class, 'storeBlog']);
    Route::post('/blogs/reorder', [SuperadminController::class, 'reorderBlogs']);
    Route::put('/blogs/{id}', [SuperadminController::class, 'updateBlog']);
    Route::delete('/blogs/{id}', [SuperadminController::class, 'deleteBlog']);

    Route::get('/faqs', [SuperadminController::class, 'faqs']);
    Route::post('/faqs', [SuperadminController::class, 'storeFaq']);
    Route::put('/faqs/{id}', [SuperadminController::class, 'updateFaq']);
    Route::post('/faqs/reorder', [SuperadminController::class, 'reorderFaqs']);
    Route::delete('/faqs/{id}', [SuperadminController::class, 'deleteFaq']);

    Route::get('/inquiries', [SuperadminController::class, 'inquiries']);
    Route::patch('/inquiries/{id}', [SuperadminController::class, 'updateInquiry']);

    Route::get('/ratings', [SuperadminController::class, 'ratings']);
    Route::patch('/ratings/{id}', [SuperadminController::class, 'updateRating']);
    Route::delete('/ratings/{id}', [SuperadminController::class, 'deleteRating']);

    Route::get('/stories', [SuperadminController::class, 'stories']);
    Route::get('/stories/{id}', [SuperadminController::class, 'showStory']);
    Route::post('/stories', [SuperadminController::class, 'storeStory']);
    Route::put('/stories/{id}', [SuperadminController::class, 'updateStory']);
    Route::delete('/stories/{id}', [SuperadminController::class, 'deleteStory']);

    Route::get('/settings', [SuperadminController::class, 'settings']);
    Route::post('/settings', [SuperadminController::class, 'updateSettings']);

    Route::get('/support-tickets', [SuperadminController::class, 'supportTickets']);
    Route::patch('/support-tickets/{id}/status', [SuperadminController::class, 'updateTicketStatus']);

    Route::get('/permissions', [SuperadminController::class, 'permissions']);
    Route::get('/roles', [SuperadminController::class, 'roles']);
    Route::post('/roles', [SuperadminController::class, 'storeRole']);
    Route::put('/roles/{id}', [SuperadminController::class, 'updateRole']);
    Route::delete('/roles/{id}', [SuperadminController::class, 'deleteRole']);

    Route::get('/users', [SuperadminController::class, 'users']);
    Route::post('/users', [SuperadminController::class, 'storeUser']);
    Route::put('/users/{id}', [SuperadminController::class, 'updateUser']);
    Route::patch('/users/{id}/password', [SuperadminController::class, 'updateUserPassword']);
    Route::delete('/users/{id}', [SuperadminController::class, 'deleteUser']);
    Route::post('/business-accounts', [SuperadminController::class, 'createBusinessAccount']);

    Route::get('/notification-management/rules', [NotificationManagementController::class, 'rules']);
    Route::put('/notification-management/rules/{id}', [NotificationManagementController::class, 'updateRule']);
    Route::get('/notification-management/logs', [NotificationManagementController::class, 'logs']);

    Route::get('/analytics', [AnalyticsController::class, 'index']);

    // Superadmin Realstate Module Endpoints
    Route::prefix('realstate')->group(function () {
        Route::get('/accounts', [RealstateSuperadminController::class, 'accounts']);
        Route::patch('/accounts/{id}/verification', [RealstateSuperadminController::class, 'updateAccountVerification']);

        Route::get('/property-types', [RealstateSuperadminController::class, 'propertyTypes']);
        Route::post('/property-types', [RealstateSuperadminController::class, 'storePropertyType']);
        Route::put('/property-types/{id}', [RealstateSuperadminController::class, 'updatePropertyType']);
        Route::delete('/property-types/{id}', [RealstateSuperadminController::class, 'deletePropertyType']);

        Route::get('/properties', [RealstateSuperadminController::class, 'properties']);
        Route::get('/properties/{id}', [RealstateSuperadminController::class, 'showProperty']);
        Route::post('/properties', [RealstateSuperadminController::class, 'storePropertyOnBehalf']);
        Route::patch('/properties/{id}', [RealstateSuperadminController::class, 'updateProperty']);
        Route::delete('/properties/{id}', [RealstateSuperadminController::class, 'deleteProperty']);
    });
});

// Realstate Public Endpoints
Route::prefix('realstate')->group(function () {
    Route::get('/property-types', [RealstatePublicController::class, 'propertyTypes']);
    Route::get('/properties', [RealstatePublicController::class, 'properties']);
    Route::get('/properties/{slug}', [RealstatePublicController::class, 'showProperty']);
    Route::post('/properties/{id}/inquire', [RealstatePublicController::class, 'submitInquiry']);
    Route::get('/partners', [RealstatePublicController::class, 'partners']);
    Route::get('/partners/{slug}', [RealstatePublicController::class, 'showPartner']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/favorites', [RealstatePublicController::class, 'favorites']);
        Route::post('/properties/{id}/favorite', [RealstatePublicController::class, 'toggleFavorite']);
    });
});

// Realstate Dashboard Endpoints (Agency, Builder, Developer, Agent, Superadmin)
Route::middleware(['auth:sanctum', 'role:agency,builder,developer,agent,superadmin'])->prefix('realstate/dashboard')->group(function () {
    Route::get('/overview', [RealstateDashboardController::class, 'overview']);
    Route::get('/profile', [RealstateDashboardController::class, 'profile']);
    Route::post('/profile', [RealstateDashboardController::class, 'updateProfile']);

    Route::get('/properties', [RealstateDashboardController::class, 'properties']);
    Route::get('/properties/{id}', [RealstateDashboardController::class, 'showProperty']);
    Route::post('/properties', [RealstateDashboardController::class, 'storeProperty']);
    Route::post('/properties/bulk', [RealstateDashboardController::class, 'bulkStoreProperties']);
    Route::post('/properties/{id}', [RealstateDashboardController::class, 'updateProperty']);
    Route::patch('/properties/{id}', [RealstateDashboardController::class, 'updateProperty']);
    Route::delete('/properties/{id}', [RealstateDashboardController::class, 'deleteProperty']);

    Route::get('/agents', [RealstateDashboardController::class, 'agents']);
    Route::post('/agents', [RealstateDashboardController::class, 'storeAgent']);
    Route::get('/agents/{agentId}/history', [RealstateDashboardController::class, 'agentHistory']);

    Route::get('/messages', [RealstateDashboardController::class, 'messages']);
    Route::post('/messages', [RealstateDashboardController::class, 'sendMessage']);

    Route::get('/inquiries', [RealstateDashboardController::class, 'inquiries']);
    Route::patch('/inquiries/{id}', [RealstateDashboardController::class, 'updateInquiry']);

    Route::get('/notification-settings', [RealstateDashboardController::class, 'getNotificationSettings']);
    Route::put('/notification-settings', [RealstateDashboardController::class, 'updateNotificationSettings']);
});
