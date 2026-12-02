<?php

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Controller;
use App\Repositories\Contracts\NotificationRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Shared - Notifications
 */
class NotificationController extends Controller
{
    public function __construct(protected NotificationRepositoryInterface $notificationRepo) {}

    public function index(Request $request): JsonResponse
    {
        $module = $request->query('module');
        $perPage = min(max($request->integer('per_page', 20), 1), 50);

        return response()->json([
            'notifications' => $this->notificationRepo->paginateForUser($request->user()->id, $module, $perPage),
            'unread_count' => $this->notificationRepo->unreadCountForUser($request->user()->id, $module),
        ]);
    }

    public function markRead(Request $request, int $id): JsonResponse
    {
        $this->notificationRepo->markAsRead($id, $request->user()->id);

        return response()->json(['message' => 'Notification marked as read.']);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $module = $request->query('module');
        $count = $this->notificationRepo->markAllAsRead($request->user()->id, $module);

        return response()->json(['message' => "{$count} notifications marked as read."]);
    }
}
