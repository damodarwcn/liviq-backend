<?php

namespace App\Repositories\Contracts;

use Illuminate\Database\Eloquent\Collection;

interface CategoryRepositoryInterface extends BaseRepositoryInterface
{
    public function getByModule(string $module, bool $onlyActive = true, bool $onlyHome = false): Collection;

    public function reorder(string $module, array $orderedIds): void;
}
