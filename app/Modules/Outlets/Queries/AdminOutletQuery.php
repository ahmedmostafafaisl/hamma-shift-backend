<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Queries;

use App\Modules\Outlets\Models\Outlet;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** Dashboard outlet table: page pagination (ADR-005), every status, optional deleted rows. */
final class AdminOutletQuery
{
    /**
     * @param  array{status?: string, category?: string, city?: string, q?: string|null, trashed?: string, per_page?: int}  $filters
     * @return LengthAwarePaginator<int, Outlet>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $status = $filters['status'] ?? null;
        $category = $filters['category'] ?? null;
        $city = $filters['city'] ?? null;
        $search = $filters['q'] ?? null;
        $trashed = $filters['trashed'] ?? null;

        return Outlet::query()
            ->when($trashed === 'with', fn ($q) => $q->withTrashed())
            ->when($trashed === 'only', fn ($q) => $q->onlyTrashed())
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->when($category !== null, fn ($q) => $q->where('category', $category))
            ->when($city !== null, fn ($q) => $q->whereHas('branches', fn ($b) => $b->where('city_id', $city)))
            ->when(is_string($search) && $search !== '', function ($q) use ($search): void {
                $like = '%'.addcslashes((string) $search, '\\%_').'%';
                $q->where(fn ($w) => $w->where('name_ar', 'like', $like)->orWhere('name_en', 'like', $like));
            })
            ->with(['badges', 'media'])
            ->withCount('branches')
            ->orderBy('name_en')
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 25)
            ->withQueryString();
    }
}
