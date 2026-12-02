<?php

namespace App\Repositories\Contracts;

use App\Models\Business;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface BusinessRepositoryInterface extends BaseRepositoryInterface
{
    public function findBySlug(string $slug): ?Business;

    public function findByPlaceId(string $placeId): ?Business;

    public function getForOwner(int $userId): Collection;

    public function paginatePublic(array $filters, int $perPage = 15): LengthAwarePaginator;

    public function paginateAdmin(array $filters, int $perPage = 15): LengthAwarePaginator;
}
