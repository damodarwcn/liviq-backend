<?php

namespace App\Repositories\Eloquent;

use App\Models\Category;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class CategoryRepository extends BaseRepository implements CategoryRepositoryInterface
{
    public function __construct(Category $model)
    {
        parent::__construct($model);
    }

    public function getByModule(string $module, bool $onlyActive = true, bool $onlyHome = false): Collection
    {
        return $this->model->newQuery()
            ->where('module', $module)
            ->when($onlyActive, fn ($q) => $q->where('is_active', true))
            ->when($onlyHome, fn ($q) => $q->where('show_on_home', true))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    public function reorder(string $module, array $orderedIds): void
    {
        foreach ($orderedIds as $index => $id) {
            $this->model->newQuery()
                ->where('module', $module)
                ->where('id', $id)
                ->update(['sort_order' => $index + 1]);
        }
    }
}
