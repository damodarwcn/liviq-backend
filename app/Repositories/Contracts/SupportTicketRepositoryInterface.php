<?php

namespace App\Repositories\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface SupportTicketRepositoryInterface extends BaseRepositoryInterface
{
    public function paginateForUser(int $userId, ?string $module = null, int $perPage = 15): LengthAwarePaginator;

    public function paginateAdmin(array $filters, int $perPage = 15): LengthAwarePaginator;
}
