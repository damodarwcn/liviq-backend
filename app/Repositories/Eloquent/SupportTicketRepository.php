<?php

namespace App\Repositories\Eloquent;

use App\Models\SupportTicket;
use App\Repositories\Contracts\SupportTicketRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class SupportTicketRepository extends BaseRepository implements SupportTicketRepositoryInterface
{
    public function __construct(SupportTicket $model)
    {
        parent::__construct($model);
    }

    public function paginateForUser(int $userId, ?string $module = null, int $perPage = 15): LengthAwarePaginator
    {
        return $this->model->newQuery()
            ->with(['business:id,name', 'messages.user:id,name,role'])
            ->where('user_id', $userId)
            ->when($module, fn ($q) => $q->where('module', $module))
            ->latest()
            ->paginate($perPage);
    }

    public function paginateAdmin(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return $this->model->newQuery()
            ->with(['user:id,name,email,phone', 'business:id,name', 'messages.user:id,name,role'])
            ->when($filters['module'] ?? null, fn ($q, $module) => $q->where('module', $module))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['search'] ?? null, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('ticket_number', 'like', "%{$search}%")
                        ->orWhere('subject', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate($perPage);
    }
}
