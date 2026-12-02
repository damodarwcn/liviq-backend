<?php

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Repositories\Contracts\SupportTicketRepositoryInterface;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * @tags Shared - Support Tickets
 */
class SupportTicketController extends Controller
{
    public function __construct(
        protected SupportTicketRepositoryInterface $ticketRepo,
        protected NotificationService $notificationService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $module = $request->query('module', 'business');
        $tickets = $this->ticketRepo->paginateForUser($request->user()->id, $module);

        return response()->json($tickets);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module' => ['nullable', 'string', 'max:30'],
            'business_id' => ['nullable', 'integer', 'exists:businesses,id'],
            'subject' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:50'],
            'priority' => ['nullable', 'in:low,medium,high,urgent'],
            'message' => ['required', 'string'],
        ]);

        $ticket = SupportTicket::create([
            'ticket_number' => 'TKT-' . strtoupper(Str::random(8)),
            'module' => $validated['module'] ?? 'business',
            'user_id' => $request->user()->id,
            'business_id' => $validated['business_id'] ?? null,
            'subject' => $validated['subject'],
            'category' => $validated['category'] ?? 'general',
            'priority' => $validated['priority'] ?? 'medium',
            'status' => 'open',
        ]);

        SupportTicketMessage::create([
            'support_ticket_id' => $ticket->id,
            'user_id' => $request->user()->id,
            'message' => $validated['message'],
            'is_admin_reply' => false,
        ]);

        $this->notificationService->notifySuperadmins(
            $ticket->module,
            'support_ticket_created',
            'New Support Ticket',
            "{$request->user()->name} opened ticket {$ticket->ticket_number}: {$ticket->subject}",
            ['ticket_id' => $ticket->id]
        );

        return response()->json([
            'message' => 'Support ticket created.',
            'data' => $ticket->load('messages.user:id,name,role'),
        ], 201);
    }

    public function reply(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string'],
        ]);

        $ticket = SupportTicket::findOrFail($id);
        $isAdmin = in_array($request->user()->role, ['superadmin', 'staff'], true);

        if (! $isAdmin && $ticket->user_id !== $request->user()->id) {
            abort(403, 'Unauthorized.');
        }

        $msg = SupportTicketMessage::create([
            'support_ticket_id' => $ticket->id,
            'user_id' => $request->user()->id,
            'message' => $validated['message'],
            'is_admin_reply' => $isAdmin,
        ]);

        if ($isAdmin) {
            $ticket->update(['status' => 'in_progress']);
            $this->notificationService->notifyUser(
                $ticket->user_id,
                $ticket->module,
                'support_ticket_reply',
                'Support Ticket Reply',
                "Admin replied to ticket {$ticket->ticket_number}.",
                ['ticket_id' => $ticket->id]
            );
        }

        return response()->json([
            'message' => 'Reply sent.',
            'data' => $msg->load('user:id,name,role'),
        ]);
    }
}
