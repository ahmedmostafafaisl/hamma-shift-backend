<?php

declare(strict_types=1);

namespace App\Modules\Identity\Queries;

use App\Modules\Identity\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** GET /admin/staff: staff members, optionally filtered by role and by name or email. */
final class StaffQuery
{
    /** @return LengthAwarePaginator<int, User> */
    public function paginate(?string $role, ?string $search, int $perPage): LengthAwarePaginator
    {
        return User::query()
            ->role($role !== null ? [$role] : User::STAFF_ROLES)
            ->when($search !== null && $search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes((string) $search, '\\%_').'%';
                $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('email', 'like', mb_strtolower($like)));
            })
            ->with('roles')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** One staff member; a user without a staff role is a 404. */
    public function find(string $id): User
    {
        return User::query()->role(User::STAFF_ROLES)->whereKey($id)->firstOrFail();
    }
}
