<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessNotificationSetting;
use App\Models\RealstateAccount;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(
        protected UserRepositoryInterface $userRepo,
        protected NotificationService $notificationService,
        protected SparrowSmsService $smsService,
    ) {}

    public function register(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $role = in_array($data['role'] ?? 'user', ['user', 'business', 'agency', 'builder', 'developer'], true)
                ? $data['role']
                : 'user';

            $emailOtp = (string) random_int(100000, 999999);
            $phoneOtp = ! empty($data['phone']) ? (string) random_int(100000, 999999) : null;

            /** @var User $user */
            $user = $this->userRepo->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'role' => $role,
                'email_otp' => $emailOtp,
                'phone_otp' => $phoneOtp,
                'otp_expires_at' => now()->addMinutes(30),
                'is_active' => true,
            ]);

            Log::info("Liviq OTP generated for {$user->email}", [
                'email_otp' => $emailOtp,
                'phone_otp' => $phoneOtp,
            ]);

            if ($phoneOtp && $user->phone) {
                $this->smsService->sendOtp($user->phone, $phoneOtp);
            }

            $business = null;
            if ($role === 'business') {
                BusinessNotificationSetting::create(['user_id' => $user->id]);

                if (! empty($data['business_name'])) {
                    $business = $this->createInitialBusiness($user, $data);
                }

                $this->notificationService->notifySuperadmins(
                    'business',
                    'business_registered',
                    'New Business Account Registered',
                    "{$user->name} registered a new business account" . ($business ? " ({$business->name})" : '') . '.',
                    ['user_id' => $user->id, 'business_id' => $business?->id]
                );
            }

            $realstateAccount = null;
            if (in_array($role, ['agency', 'builder', 'developer'], true)) {
                $realstateAccount = $this->createInitialRealstateAccount($user, $role, $data);

                $this->notificationService->notifySuperadmins(
                    'realstate',
                    'realstate_account_registered',
                    'New Real Estate ' . ucfirst($role) . ' Registered',
                    "{$user->name} registered a new {$role} account ({$realstateAccount->company_name}).",
                    ['user_id' => $user->id, 'account_id' => $realstateAccount->id]
                );
            }

            $token = $user->createToken('auth-token')->plainTextToken;

            return [
                'user' => $user->fresh(),
                'business' => $business,
                'realstate_account' => $realstateAccount,
                'token' => $token,
                'redirect_panel' => $this->resolvePanel($user),
                'verification' => [
                    'email_verified' => (bool) $user->email_verified_at,
                    'phone_verified' => (bool) $user->phone_verified_at,
                    'phone_required' => in_array($user->role, ['business', 'agency', 'builder', 'developer'], true),
                    'dev_email_otp' => app()->environment(['local', 'testing']) ? $emailOtp : null,
                    'dev_phone_otp' => app()->environment(['local', 'testing']) ? $phoneOtp : null,
                ],
            ];
        });
    }

    public function login(array $credentials): array
    {
        $login = $credentials['login'];
        $user = filter_var($login, FILTER_VALIDATE_EMAIL)
            ? $this->userRepo->findByEmail($login)
            : $this->userRepo->findByPhone($login);

        if (! $user || ! $user->password || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'login' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'login' => ['Your account has been suspended. Please contact support.'],
            ]);
        }

        $token = $user->createToken('auth-token')->plainTextToken;

        return [
            'user' => $user,
            'permissions' => $user->getAllPermissionSlugs(),
            'token' => $token,
            'redirect_panel' => $this->resolvePanel($user),
            'verification' => [
                'email_verified' => (bool) $user->email_verified_at,
                'phone_verified' => (bool) $user->phone_verified_at,
                'phone_required' => $user->role === 'business',
            ],
        ];
    }

    public function googleAuth(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $user = $this->userRepo->findByGoogleId($data['google_id'])
                ?? $this->userRepo->findByEmail($data['email']);

            $isNew = false;

            if (! $user) {
                $isNew = true;
                $role = in_array($data['role'] ?? 'user', ['user', 'business', 'agency', 'builder', 'developer'], true)
                    ? $data['role']
                    : 'user';

                $phoneOtp = ! empty($data['phone']) ? (string) random_int(100000, 999999) : null;

                /** @var User $user */
                $user = $this->userRepo->create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'] ?? null,
                    'google_id' => $data['google_id'],
                    'avatar' => $data['avatar'] ?? null,
                    'role' => $role,
                    'email_verified_at' => now(),
                    'phone_otp' => $phoneOtp,
                    'otp_expires_at' => $phoneOtp ? now()->addMinutes(30) : null,
                    'is_active' => true,
                ]);

                if ($phoneOtp && $user->phone) {
                    $this->smsService->sendOtp($user->phone, $phoneOtp);
                }

                if ($role === 'business') {
                    BusinessNotificationSetting::create(['user_id' => $user->id]);
                    $this->notificationService->notifySuperadmins(
                        'business',
                        'business_registered',
                        'New Business Registered via Google',
                        "{$user->name} signed up as a business via Google.",
                        ['user_id' => $user->id]
                    );
                }
            } elseif (! $user->google_id) {
                $user->update([
                    'google_id' => $data['google_id'],
                    'avatar' => $user->avatar ?? ($data['avatar'] ?? null),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ]);
            }

            if ($user->role === 'business' && ! empty($data['business_name']) && $user->businesses()->count() === 0) {
                $this->createInitialBusiness($user, $data);
            }

            $token = $user->createToken('auth-token')->plainTextToken;
            $hasRealstateAccount = in_array($user->role, ['agency', 'builder', 'developer'], true)
                ? RealstateAccount::where('user_id', $user->id)->exists()
                : false;

            return [
                'is_new_user' => $isNew,
                'user' => $user->fresh(),
                'permissions' => $user->getAllPermissionSlugs(),
                'token' => $token,
                'redirect_panel' => $this->resolvePanel($user),
                'needs_business_onboarding' => $user->role === 'business' && $user->businesses()->count() === 0,
                'needs_realstate_onboarding' => in_array($user->role, ['agency', 'builder', 'developer'], true) && ! $hasRealstateAccount,
                'verification' => [
                    'email_verified' => (bool) $user->email_verified_at,
                    'phone_verified' => (bool) $user->phone_verified_at,
                    'phone_required' => in_array($user->role, ['business', 'agency', 'builder', 'developer'], true),
                ],
            ];
        });
    }

    public function verifyEmail(User $user, string $otp): User
    {
        if ($user->email_verified_at) {
            return $user;
        }

        if ($user->email_otp !== $otp || ($user->otp_expires_at && $user->otp_expires_at->isPast())) {
            throw ValidationException::withMessages([
                'otp' => ['Invalid or expired email verification code.'],
            ]);
        }

        $user->update([
            'email_verified_at' => now(),
            'email_otp' => null,
        ]);

        return $user->fresh();
    }

    public function verifyPhone(User $user, string $otp, ?string $phone = null): User
    {
        if ($phone && $phone !== $user->phone) {
            $user->update(['phone' => $phone]);
        }

        if ($user->phone_otp !== $otp || ($user->otp_expires_at && $user->otp_expires_at->isPast())) {
            throw ValidationException::withMessages([
                'otp' => ['Invalid or expired phone verification code.'],
            ]);
        }

        $user->update([
            'phone_verified_at' => now(),
            'phone_otp' => null,
        ]);

        return $user->fresh();
    }

    public function resendOtp(User $user, string $channel, ?string $phone = null): array
    {
        $otp = (string) random_int(100000, 999999);

        if ($channel === 'email') {
            $user->update([
                'email_otp' => $otp,
                'otp_expires_at' => now()->addMinutes(30),
            ]);
        } else {
            if ($phone) {
                $user->update(['phone' => $phone]);
            }
            $targetPhone = $phone ?: $user->phone;
            if (! $targetPhone) {
                throw ValidationException::withMessages([
                    'phone' => ['Please enter a valid phone number first.'],
                ]);
            }
            $user->update([
                'phone_otp' => $otp,
                'otp_expires_at' => now()->addMinutes(30),
            ]);
            $this->smsService->sendOtp($targetPhone, $otp);
        }

        Log::info("Resent {$channel} OTP for user {$user->id}", ['otp' => $otp]);

        return [
            'channel' => $channel,
            'dev_otp' => app()->environment('local') ? $otp : null,
        ];
    }

    public function resolvePanel(User $user): string
    {
        return match ($user->role) {
            'superadmin', 'staff' => 'superadmin',
            'business' => 'business',
            'agency', 'builder', 'developer', 'agent' => 'realstate',
            default => 'user',
        };
    }

    protected function createInitialRealstateAccount(User $user, string $accountType, array $data): RealstateAccount
    {
        $companyName = $data['company_name'] ?? $data['business_name'] ?? ($user->name . ' ' . ucfirst($accountType));
        $slug = Str::slug($companyName) . '-' . Str::lower(Str::random(5));

        $upload = function (string $key, string $dir) use ($data) {
            $val = $data[$key] ?? null;
            if ($val instanceof \Illuminate\Http\UploadedFile) {
                return '/storage/' . $val->store($dir, 'public');
            }
            return is_string($val) ? $val : null;
        };

        return RealstateAccount::create([
            'user_id' => $user->id,
            'account_type' => $accountType,
            'company_name' => $companyName,
            'slug' => $slug,
            'email' => $user->email,
            'phone' => $user->phone ?? '',
            'owner_name' => $data['owner_name'] ?? $user->name,
            'owner_phone' => $data['owner_phone'] ?? $user->phone,
            'owner_email' => $data['owner_email'] ?? $user->email,
            'owner_citizenship_number' => $data['owner_citizenship_number'] ?? null,
            'registration_number' => $data['registration_number'] ?? null,
            'pan_vat_number' => $data['pan_vat_number'] ?? null,
            'logo' => $upload('logo', 'realstate/logos'),
            'registration_certificate' => $upload('registration_certificate', 'realstate/docs'),
            'pan_vat_photo' => $upload('pan_vat_photo', 'realstate/docs'),
            'owner_id_photo' => $upload('owner_id_photo', 'realstate/docs'),
            'owner_photo' => $upload('owner_photo', 'realstate/docs'),
            'province_id' => $data['province_id'] ?? null,
            'province_name' => $data['province_name'] ?? null,
            'district_id' => $data['district_id'] ?? null,
            'district_name' => $data['district_name'] ?? null,
            'municipality_id' => $data['municipality_id'] ?? null,
            'municipality_name' => $data['municipality_name'] ?? null,
            'full_address' => $data['full_address'] ?? ($data['address'] ?? null),
            'verification_status' => 'pending',
            'is_active' => true,
        ]);
    }

    public function completeRealstateOnboarding(User $user, array $data): array
    {
        return DB::transaction(function () use ($user, $data) {
            $phoneOtp = (string) random_int(100000, 999999);

            $user->update([
                'role' => $data['role'],
                'phone' => $data['phone'],
                'phone_otp' => $phoneOtp,
                'otp_expires_at' => now()->addMinutes(30),
            ]);

            $this->smsService->sendOtp($data['phone'], $phoneOtp);

            $account = null;
            if (in_array($data['role'], ['agency', 'builder', 'developer'], true)) {
                $existing = RealstateAccount::where('user_id', $user->id)->first();
                $account = $existing ?: $this->createInitialRealstateAccount($user, $data['role'], $data);
            }

            return [
                'user' => $user->fresh(),
                'realstate_account' => $account,
                'redirect_panel' => $this->resolvePanel($user->fresh()),
                'dev_phone_otp' => app()->environment(['local', 'testing']) ? $phoneOtp : null,
            ];
        });
    }

    protected function createInitialBusiness(User $user, array $data): Business
    {
        $slug = Str::slug($data['business_name']) . '-' . Str::lower(Str::random(5));

        $logoPath = ($data['logo'] ?? null) instanceof \Illuminate\Http\UploadedFile
            ? '/storage/' . $data['logo']->store('businesses/logos', 'public')
            : ($data['logo'] ?? null);

        return Business::create([
            'user_id' => $user->id,
            'name' => $data['business_name'],
            'slug' => $slug,
            'logo' => $logoPath,
            'province_id' => $data['province_id'] ?? null,
            'province_name' => $data['province_name'] ?? null,
            'district_id' => $data['district_id'] ?? null,
            'district_name' => $data['district_name'] ?? null,
            'municipality_id' => $data['municipality_id'] ?? null,
            'municipality_name' => $data['municipality_name'] ?? null,
            'ward' => $data['ward'] ?? null,
            'street_address' => $data['street_address'] ?? null,
            'full_address' => $data['full_address'] ?? ($data['address'] ?? null),
            'phone' => $user->phone,
            'email' => $user->email,
            'source' => 'manual',
            'is_claimed' => true,
            'verification_status' => 'pending',
        ]);
    }
}
