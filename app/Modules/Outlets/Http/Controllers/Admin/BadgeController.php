<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Controllers\Admin;

use App\Modules\Identity\Models\User;
use App\Modules\Outlets\Actions\ManageOutletBadge;
use App\Modules\Outlets\Enums\OutletBadge;
use App\Modules\Outlets\Http\Requests\BadgeRequest;
use App\Modules\Outlets\Http\Resources\AdminOutletResource;
use App\Modules\Outlets\Models\Outlet;
use Illuminate\Http\Response;

final class BadgeController
{
    public function grant(BadgeRequest $request, string $outlet, string $badge, ManageOutletBadge $action): AdminOutletResource
    {
        $model = Outlet::query()->findOrFail($outlet);
        $note = $request->validated('note');
        $action->grant(self::actor($request), $model, OutletBadge::from($badge), is_string($note) ? $note : null);

        return new AdminOutletResource($model->refresh()->load(['badges', 'media']));
    }

    public function revoke(BadgeRequest $request, string $outlet, string $badge, ManageOutletBadge $action): Response
    {
        $action->revoke(self::actor($request), Outlet::query()->findOrFail($outlet), OutletBadge::from($badge));

        return response()->noContent();
    }

    private static function actor(BadgeRequest $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
