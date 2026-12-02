<?php

namespace App\Repositories\Eloquent;

use App\Models\AppNotification;
use App\Repositories\Contracts\NotificationRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class NotificationRepository extends BaseRepository implements NotificationRepositoryInterface
{
    public function __construct(AppNotification $model)
    {
        parent::__construct($model);
    }

    public function paginateForUser(int $userId, ?string $module = null, int $perPage = 20): LengthAwarePaginator
    {
        return $this->model->newQuery()
            ->where('user_id', $userId)
            ->when($module, fn ($q) => $q->where('module', $module))
            ->latest()
            ->paginate($perPage);
    }

    public function unreadCountForUser(int $userId, ?string $module = null): int
    {
        return $this->model->newQuery()
            ->where('user_id', $userId)
            ->when($module, fn ($q) => $q->where('module', $module))
            ->where('is_read', false)
            ->count();
    }

    public function markAsRead(int $notificationId, int $userId): bool
    {
        return $this->model->newQuery()
            ->where('id', $notificationId)
            ->where('user_id', $userId)
            ->update(['is_read' => true, 'read_at' => now()]) > 0;
    }

    public function markAllAsRead(int $userId, ?string $module = null): int
    {
        return $this->model->newQuery()
            ->where('user_id', $userId)
            ->when($module, fn ($q) => $q->where('module', $module))
            ->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);
    }
}
