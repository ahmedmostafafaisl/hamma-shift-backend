<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Modules\Identity\Actions\CreateStaff;
use App\Modules\Identity\Actions\RemoveStaffRoles;
use App\Modules\Identity\Actions\ResetStaffTwoFactor;
use App\Modules\Identity\Actions\UpdateStaff;
use App\Modules\Identity\Http\Requests\CreateStaffRequest;
use App\Modules\Identity\Http\Requests\StaffIndexRequest;
use App\Modules\Identity\Http\Requests\StaffMemberRequest;
use App\Modules\Identity\Http\Resources\StaffSummaryResource;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Queries\StaffQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class StaffController
{
    public function index(StaffIndexRequest $request, StaffQuery $query): AnonymousResourceCollection
    {
        $page = $query->paginate(
            $request->filled('role') ? (string) $request->string('role') : null,
            $request->filled('search') ? (string) $request->string('search') : null,
            $request->integer('per_page', 25),
        );

        return StaffSummaryResource::collection($page);
    }

    public function store(CreateStaffRequest $request, CreateStaff $action): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $staff = $action->execute($actor, (string) $request->string('name'), (string) $request->string('email'), $request->roles());

        return (new StaffSummaryResource($staff))->response()->setStatusCode(201);
    }

    public function update(StaffMemberRequest $request, UpdateStaff $action): StaffSummaryResource
    {
        /** @var array{name?: string|null, roles?: list<string>, status?: string} $data */
        $data = $request->validated();

        return new StaffSummaryResource($action->execute($request->actor(), $request->staff(), $data));
    }

    public function removeRoles(StaffMemberRequest $request, RemoveStaffRoles $action): Response
    {
        $action->execute($request->actor(), $request->staff());

        return response()->noContent();
    }

    public function resetTwoFactor(StaffMemberRequest $request, ResetStaffTwoFactor $action): Response
    {
        $action->execute($request->actor(), $request->staff());

        return response()->noContent();
    }
}
