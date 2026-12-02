<?php

namespace App\Repositories\Eloquent;

use App\Models\Business;
use App\Repositories\Contracts\BusinessRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class BusinessRepository extends BaseRepository implements BusinessRepositoryInterface
{
    public function __construct(Business $model)
    {
        parent::__construct($model);
    }

    public function findBySlug(string $slug): ?Business
    {
        return $this->model->newQuery()
            ->with(['category', 'owner:id,name,email,phone,avatar', 'services' => fn ($q) => $q->where('is_active', true)])
            ->withAvg(['reviews' => fn ($q) => $q->where('is_visible', true)], 'rating')
            ->withCount(['reviews' => fn ($q) => $q->where('is_visible', true)])
            ->where('slug', $slug)
            ->first();
    }

    public function findByPlaceId(string $placeId): ?Business
    {
        return $this->model->newQuery()->where('place_id', $placeId)->first();
    }

    public function getForOwner(int $userId): Collection
    {
        return $this->model->newQuery()
            ->with(['category', 'services', 'stories'])
            ->withCount(['services', 'reviews', 'appointments'])
            ->where('user_id', $userId)
            ->orderBy('sort_order')
            ->latest()
            ->get();
    }

    public function paginatePublic(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return $this->model->newQuery()
            ->with(['category:id,name,slug,icon'])
            ->withAvg(['reviews' => fn ($q) => $q->where('is_visible', true)], 'rating')
            ->withCount(['reviews' => fn ($q) => $q->where('is_visible', true)])
            ->where('is_active', true)
            ->when($filters['verified_only'] ?? false, fn ($q) => $q->where('verification_status', 'verified'))
            ->when($filters['search'] ?? null, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('full_address', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($filters['category_id'] ?? null, fn ($q, $catId) => $q->where('category_id', $catId))
            ->when($filters['district_id'] ?? null, fn ($q, $distId) => $q->where('district_id', $distId))
            ->when($filters['municipality_id'] ?? null, fn ($q, $munId) => $q->where('municipality_id', $munId))
            ->when(isset($filters['is_claimed']), fn ($q) => $q->where('is_claimed', (bool) $filters['is_claimed']))
            ->orderByDesc('is_featured')
            ->orderBy('sort_order')
            ->latest()
            ->paginate($perPage);
    }

    public function paginateAdmin(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return $this->model->newQuery()
            ->with(['category:id,name,slug', 'owner:id,name,email,phone'])
            ->withCount(['services', 'reviews', 'reports'])
            ->when($filters['search'] ?? null, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('pan_vat_number', 'like', "%{$search}%")
                        ->orWhere('registration_number', 'like', "%{$search}%")
                        ->orWhere('full_address', 'like', "%{$search}%");
                });
            })
            ->when($filters['verification_status'] ?? null, fn ($q, $status) => $q->where('verification_status', $status))
            ->when($filters['category_id'] ?? null, fn ($q, $catId) => $q->where('category_id', $catId))
            ->orderBy('sort_order')
            ->latest()
            ->paginate($perPage);
    }
}
