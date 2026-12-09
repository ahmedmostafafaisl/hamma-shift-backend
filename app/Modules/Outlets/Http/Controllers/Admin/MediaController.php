<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Controllers\Admin;

use App\Modules\Identity\Models\User;
use App\Modules\Outlets\Actions\ManageOutletMedia;
use App\Modules\Outlets\Http\Requests\MediaRequest;
use App\Modules\Outlets\Http\Resources\AdminOutletResource;
use App\Modules\Outlets\Models\Outlet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

final class MediaController
{
    public function store(MediaRequest $request, string $outlet, string $collection, ManageOutletMedia $action): JsonResponse
    {
        $model = Outlet::query()->findOrFail($outlet);
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $action->upload(self::actor($request), $model, $collection, $file);

        return (new AdminOutletResource($model->refresh()->load(['badges', 'media'])))->response()->setStatusCode(201);
    }

    public function destroy(Request $request, string $outlet, int $media, ManageOutletMedia $action): Response
    {
        Gate::forUser($request->user())->authorize('update', Outlet::class);
        $action->delete(self::actor($request), Outlet::query()->findOrFail($outlet), $media);

        return response()->noContent();
    }

    public function order(MediaRequest $request, string $outlet, ManageOutletMedia $action): AdminOutletResource
    {
        $model = Outlet::query()->findOrFail($outlet);
        /** @var list<int> $ids */
        $ids = array_map('intval', (array) $request->validated('ids'));
        $action->reorder(self::actor($request), $model, $ids);

        return new AdminOutletResource($model->refresh()->load(['badges', 'media']));
    }

    private static function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
