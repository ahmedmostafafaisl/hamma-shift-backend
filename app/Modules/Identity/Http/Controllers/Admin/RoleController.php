<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Modules\Identity\Actions\UpdateRolePermissions;
use App\Modules\Identity\Http\Requests\UpdateRolePermissionsRequest;
use App\Modules\Identity\Http\Resources\RoleResource;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Queries\RoleQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

final class RoleController
{
    public function index(Request $request, RoleQuery $query): AnonymousResourceCollection
    {
        Gate::forUser($request->user())->authorize('viewAny', Role::class);

        return RoleResource::collection($query->all());
    }

    public function updatePermissions(UpdateRolePermissionsRequest $request, UpdateRolePermissions $action): RoleResource
    {
        /** @var User $actor */
        $actor = $request->user();

        return new RoleResource($action->execute($actor, $request->role(), $request->permissions()));
    }
}
