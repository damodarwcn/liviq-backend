<?php

namespace App\Services;

use App\Models\BusinessNotificationSetting;
use App\Models\User;
use App\Repositories\Contracts\NotificationRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;

class NotificationService
{
    public function __construct(
        protected NotificationRepositoryInterface $notificationRepo,
        protected UserRepositoryInterface $userRepo,
    ) {}

    public function notifyUser(
        int $userId,
        string $module,
        string $type,
        string $title,
        string $message,
        array $data = []
    ): void {
        $this->notificationRepo->create([
            'user_id' => $userId,
            'module' => $module,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => $data,
        ]);
    }

    public function notifySuperadmins(
        string $module,
        string $type,
        string $title,
        string $message,
        array $data = []
    ): void {
        $admins = $this->userRepo->getSuperadmins();

        foreach ($admins as $admin) {
            $this->notifyUser($admin->id, $module, $type, $title, $message, $data);
        }
    }

    public function notifyBusinessOwner(
        User $owner,
        string $settingKey,
        string $type,
        string $title,
        string $message,
        array $data = []
    ): void {
        $settings = BusinessNotificationSetting::firstOrCreate(
            ['user_id' => $owner->id],
            [
                'notify_new_review' => true,
                'notify_new_appointment' => true,
                'notify_new_message' => true,
                'notify_new_report' => true,
                'notify_verification_updates' => true,
                'email_notifications' => true,
            ]
        );

        if (! ($settings->{$settingKey} ?? true)) {
            return;
        }

        $this->notifyUser($owner->id, 'business', $type, $title, $message, $data);
    }
}
