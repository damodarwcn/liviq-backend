<?php

namespace App\Repositories\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface NotificationRepositoryInterface extends BaseRepositoryInterface
{
    public function paginateForUser(int $userId, ?string $module = null, int $perPage = 20): LengthAwarePaginator;

    public function unreadCountForUser(int $userId, ?string $module = null): int;

    public function markAsRead(int $notificationId, int $userId): bool;

    public function markAllAsRead(int $userId, ?string $module = null): int;
}
