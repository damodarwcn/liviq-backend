<?php

namespace App\Http\Controllers\Api\V1\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\NotificationLog;
use App\Models\NotificationRule;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Superadmin Notification Management
 */
class NotificationManagementController extends Controller
{
    public function __construct(
        protected NotificationService $notificationService,
    ) {}

    public function rules(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');
        $this->notificationService->ensureDefaultRules($module);

        $rules = NotificationRule::where('module', $module)
            ->orderBy('section')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $rules,
            'channel_status' => $this->notificationService->getChannelStatus(),
        ]);
    }

    public function updateRule(Request $request, int $id): JsonResponse
    {
        $rule = NotificationRule::findOrFail($id);

        $validated = $request->validate([
            'enable_internal' => ['sometimes', 'boolean'],
            'enable_email' => ['sometimes', 'boolean'],
            'enable_sms' => ['sometimes', 'boolean'],
            'internal_title_template' => ['nullable', 'string', 'max:255'],
            'internal_body_template' => ['nullable', 'string'],
            'email_subject_template' => ['nullable', 'string', 'max:255'],
            'email_body_template' => ['nullable', 'string'],
            'sms_body_template' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $channelStatus = $this->notificationService->getChannelStatus();

        if (! empty($validated['enable_email']) && ! $channelStatus['email']['configured']) {
            return response()->json([
                'message' => $channelStatus['email']['reason'],
                'channel' => 'email',
            ], 422);
        }

        if (! empty($validated['enable_sms']) && ! $channelStatus['sms']['configured']) {
            return response()->json([
                'message' => $channelStatus['sms']['reason'],
                'channel' => 'sms',
            ], 422);
        }

        $rule->update($validated);

        return response()->json([
            'message' => 'Notification rule & templates updated.',
            'data' => $rule->fresh(),
        ]);
    }

    public function logs(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');
        $channel = $request->query('channel');
        $status = $request->query('status');
        $search = $request->query('search');

        $logs = NotificationLog::with('recipient:id,name,email,phone')
            ->where('module', $module)
            ->when($channel, fn ($q, $c) => $q->where('channel', $c))
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->when($search, function ($q, $s) {
                $q->where(fn ($sub) => $sub
                    ->where('action_key', 'like', "%{$s}%")
                    ->orWhere('recipient_address', 'like', "%{$s}%")
                    ->orWhere('subject', 'like', "%{$s}%")
                    ->orWhere('body', 'like', "%{$s}%"));
            })
            ->latest()
            ->paginate(20);

        return response()->json($logs);
    }
}
