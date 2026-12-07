<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * @tags Auth (Shared)
 */
class AuthController extends Controller
{
    public function __construct(protected AuthService $authService) {}

    /**
     * Register a new User or Business account.
     */
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'in:user,business,agency,builder,developer'],
            // Optional step fields for business / realstate registration
            'business_name' => ['nullable', 'string', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'owner_name' => ['nullable', 'string', 'max:255'],
            'owner_phone' => ['nullable', 'string', 'max:30'],
            'owner_email' => ['nullable', 'email', 'max:255'],
            'owner_citizenship_number' => ['nullable', 'string', 'max:80'],
            'registration_number' => ['nullable', 'string', 'max:80'],
            'pan_vat_number' => ['nullable', 'string', 'max:80'],
            'registration_certificate' => ['nullable'],
            'pan_vat_photo' => ['nullable'],
            'owner_id_photo' => ['nullable'],
            'owner_photo' => ['nullable'],
            'address' => ['nullable', 'string', 'max:500'],
            'full_address' => ['nullable', 'string', 'max:500'],
            'province_id' => ['nullable', 'integer'],
            'province_name' => ['nullable', 'string', 'max:120'],
            'district_id' => ['nullable', 'integer'],
            'district_name' => ['nullable', 'string', 'max:120'],
            'municipality_id' => ['nullable', 'integer'],
            'municipality_name' => ['nullable', 'string', 'max:120'],
            'ward' => ['nullable', 'string', 'max:20'],
            'street_address' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable'],
        ]);

        if (in_array($validated['role'], ['business', 'agency', 'builder', 'developer'], true) && empty($validated['phone'])) {
            return response()->json([
                'message' => 'Phone number is required for company/business registration.',
                'errors' => ['phone' => ['Phone number is required for this account type.']],
            ], 422);
        }

        $result = $this->authService->register($validated);

        return response()->json([
            'message' => 'Registration successful. Please verify your account.',
            'data' => $result,
        ], 201);
    }

    /**
     * Login with email or phone and password.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $result = $this->authService->login($validated);

        return response()->json([
            'message' => 'Login successful.',
            'data' => $result,
        ]);
    }

    public function googleRedirect(Request $request): JsonResponse
    {
        $clientId = config('services.google.client_id');
        if (! $clientId) {
            return response()->json([
                'message' => 'Google OAuth is not configured yet (missing GOOGLE_CLIENT_ID in backend .env).',
            ], 422);
        }

        $role = in_array($request->query('role', 'business'), ['user', 'business', 'agency', 'builder', 'developer'], true)
            ? $request->query('role', 'business')
            : 'business';

        $redirectUri = $request->query('redirect_uri') ?: config('services.google.redirect');
        $state = base64_encode(json_encode(['role' => $role]));

        $url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'access_type' => 'offline',
            'prompt' => 'select_account',
            'state' => $state,
        ]);

        return response()->json(['url' => $url]);
    }

    public function googleCallback(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
            'redirect_uri' => ['nullable', 'string'],
            'state' => ['nullable', 'string'],
        ]);

        $clientId = config('services.google.client_id');
        $clientSecret = config('services.google.client_secret');
        $redirectUri = $validated['redirect_uri'] ?? config('services.google.redirect');

        if (! $clientId || ! $clientSecret) {
            return response()->json([
                'message' => 'Google OAuth credentials are missing in backend .env.',
            ], 422);
        }

        $http = Http::withOptions([
            'verify' => ! app()->environment('local'),
        ]);

        $tokenRes = $http->asForm()->post('https://oauth2.googleapis.com/token', [
            'code' => $validated['code'],
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code',
        ]);

        if (! $tokenRes->ok()) {
            return response()->json([
                'message' => 'Failed to exchange Google authorization code.',
                'details' => $tokenRes->json(),
            ], 422);
        }

        $accessToken = $tokenRes->json('access_token');
        $profileRes = $http->withToken($accessToken)->get('https://www.googleapis.com/oauth2/v3/userinfo');

        if (! $profileRes->ok()) {
            return response()->json(['message' => 'Failed to fetch Google user profile.'], 422);
        }

        $profile = $profileRes->json();
        $stateData = ! empty($validated['state'])
            ? json_decode((string) base64_decode($validated['state']), true)
            : [];

        $result = $this->authService->googleAuth([
            'google_id' => $profile['sub'],
            'email' => $profile['email'],
            'name' => $profile['name'] ?? $profile['email'],
            'avatar' => $profile['picture'] ?? null,
            'role' => $stateData['role'] ?? 'business',
        ]);

        return response()->json([
            'message' => 'Google authentication successful.',
            'data' => $result,
        ]);
    }

    /**
     * Authenticate or register via Google OAuth payload.
     */
    public function googleAuth(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'google_id' => ['required', 'string'],
            'email' => ['required', 'email'],
            'name' => ['required', 'string', 'max:255'],
            'avatar' => ['nullable', 'string'],
            'role' => ['nullable', 'in:user,business,agency,builder,developer'],
            'phone' => ['nullable', 'string', 'max:30'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'full_address' => ['nullable', 'string', 'max:500'],
            'province_id' => ['nullable', 'integer'],
            'province_name' => ['nullable', 'string'],
            'district_id' => ['nullable', 'integer'],
            'district_name' => ['nullable', 'string'],
            'municipality_id' => ['nullable', 'integer'],
            'municipality_name' => ['nullable', 'string'],
            'logo' => ['nullable', 'string'],
        ]);

        $result = $this->authService->googleAuth($validated);

        return response()->json([
            'message' => 'Google authentication successful.',
            'data' => $result,
        ]);
    }

    /**
     * Verify email using OTP code.
     */
    public function verifyEmail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'otp' => ['required', 'string', 'size:6'],
        ]);

        $user = $this->authService->verifyEmail($request->user(), $validated['otp']);

        return response()->json([
            'message' => 'Email verified successfully.',
            'data' => ['user' => $user],
        ]);
    }

    /**
     * Verify phone number using OTP code.
     */
    public function verifyPhone(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'otp' => ['required', 'string', 'size:6'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $user = $this->authService->verifyPhone($request->user(), $validated['otp'], $validated['phone'] ?? null);

        return response()->json([
            'message' => 'Phone verified successfully.',
            'data' => ['user' => $user],
        ]);
    }

    /**
     * Resend verification OTP to email or phone.
     */
    public function resendOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'channel' => ['required', 'in:email,phone'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $result = $this->authService->resendOtp($request->user(), $validated['channel'], $validated['phone'] ?? null);

        return response()->json([
            'message' => 'Verification code sent.',
            'data' => $result,
        ]);
    }

    /**
     * Get the currently authenticated user profile and onboarding status.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('roles');

        return response()->json([
            'data' => [
                'user' => $user,
                'permissions' => $user->getAllPermissionSlugs(),
                'redirect_panel' => $this->authService->resolvePanel($user),
                'verification' => [
                    'email_verified' => (bool) $user->email_verified_at,
                    'phone_verified' => (bool) $user->phone_verified_at,
                    'phone_required' => $user->role === 'business',
                ],
                'businesses_count' => $user->businesses()->count(),
            ],
        ]);
    }

    /**
     * Logout current token.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function completeRealstateOnboarding(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'in:user,agency,builder,developer'],
            'phone' => ['required', 'string', 'max:30'],
            'company_name' => ['required_unless:role,user', 'nullable', 'string', 'max:255'],
            'owner_name' => ['nullable', 'string', 'max:255'],
            'owner_phone' => ['nullable', 'string', 'max:30'],
            'owner_email' => ['nullable', 'email', 'max:255'],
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
            'registration_certificate' => ['nullable'],
            'pan_vat_photo' => ['nullable'],
            'owner_id_photo' => ['nullable'],
        ]);

        $result = $this->authService->completeRealstateOnboarding($request->user(), $validated);

        return response()->json([
            'message' => 'Profile saved. Please verify your phone number with OTP.',
            'data' => $result,
        ]);
    }
}
