<?php

declare(strict_types=1);

namespace App\Modules\Sos\Http\Controllers\App;

use App\Modules\Identity\Models\User;
use App\Modules\Sos\Actions\ManageSos;
use App\Modules\Sos\Actions\RaiseSos;
use App\Modules\Sos\Enums\SosKind;
use App\Modules\Sos\Enums\SosStatus;
use App\Modules\Sos\Http\Requests\SosRequestForm;
use App\Modules\Sos\Http\Resources\OwnSosResource;
use App\Modules\Sos\Models\SosRequest;
use App\Shared\Geo\GeoPoint;
use App\Shared\Pagination\KeysetCursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** docs/api/sos.md §3: the user's own SOS. */
final class SosController
{
    /** 201 for a new SOS, 200 when an active one from the last 10 minutes is returned (ADR-005). */
    public function store(SosRequestForm $request, RaiseSos $action): JsonResponse
    {
        $note = $request->input('note');
        [$sos, $created] = $action->execute(
            self::user($request),
            new GeoPoint((float) $request->input('lat'), (float) $request->input('lng')),
            $request->filled('accuracy_m') ? $request->integer('accuracy_m') : null,
            SosKind::tryFrom((string) $request->input('kind', '')) ?? SosKind::Other,
            is_string($note) && $note !== '' ? $note : null,
        );

        return (new OwnSosResource($sos))->response()->setStatusCode($created ? 201 : 200);
    }

    public function current(Request $request): JsonResponse
    {
        $sos = SosRequest::query()->where('user_id', self::user($request)->id)
            ->whereIn('status', SosStatus::activeValues())->latest('id')->first();

        return response()->json(['data' => $sos === null ? null : (new OwnSosResource($sos))->resolve($request)]);
    }

    public function show(Request $request, string $id): OwnSosResource
    {
        return new OwnSosResource(self::owned($request, $id));
    }

    public function index(SosRequestForm $request): JsonResponse
    {
        $perPage = KeysetCursor::perPage($request->input('per_page'));
        $cursor = KeysetCursor::decode($request->string('cursor')->toString() ?: null, ['id']);
        $rows = SosRequest::query()->where('user_id', self::user($request)->id)
            ->when($cursor !== null, fn ($q) => $q->where('id', '<', (string) ($cursor['id'] ?? '')))
            ->orderByDesc('id')->limit($perPage + 1)->get();

        $page = $rows->take($perPage);
        $last = $page->last();
        $next = $rows->count() > $perPage && $last !== null ? KeysetCursor::encode(['id' => $last->id]) : null;

        return KeysetCursor::response(OwnSosResource::collection($page)->resolve($request), $next, $perPage);
    }

    public function location(SosRequestForm $request, string $id, ManageSos $action): Response
    {
        $action->addLocation(
            self::owned($request, $id),
            new GeoPoint((float) $request->input('lat'), (float) $request->input('lng')),
            $request->filled('accuracy_m') ? $request->integer('accuracy_m') : null,
        );

        return response()->noContent();
    }

    public function cancel(Request $request, string $id, ManageSos $action): OwnSosResource
    {
        return new OwnSosResource($action->cancel(self::owned($request, $id)));
    }

    private static function owned(Request $request, string $id): SosRequest
    {
        $sos = SosRequest::query()->findOrFail($id);
        Gate::forUser(self::user($request))->authorize('own', $sos);

        return $sos;
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
