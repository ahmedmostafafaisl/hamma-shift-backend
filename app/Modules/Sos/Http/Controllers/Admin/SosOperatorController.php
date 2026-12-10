<?php

declare(strict_types=1);

namespace App\Modules\Sos\Http\Controllers\Admin;

use App\Modules\Identity\Models\User;
use App\Modules\Sos\Actions\ManageSos;
use App\Modules\Sos\Enums\SosStatus;
use App\Modules\Sos\Http\Requests\SosRequestForm;
use App\Modules\Sos\Http\Resources\OperatorSosResource;
use App\Modules\Sos\Models\SosRequest;
use App\Modules\Sos\Queries\OperatorQueue;
use App\Shared\Health\HealthAccessLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** docs/api/sos.md §4. Reads MySQL directly (works with Redis down, ADR-008). */
final class SosOperatorController
{
    public function index(SosRequestForm $request, OperatorQueue $queue): AnonymousResourceCollection
    {
        $user = self::user($request);
        Gate::forUser($user)->authorize('queue', SosRequest::class);
        $since = $request->input('filter.since');

        return OperatorSosResource::collection($queue->list(
            $user,
            $request->input('filter.status') === 'closed',
            is_string($since) ? $since : null,
            max(1, min($request->integer('per_page', 50), 100)),
        ));
    }

    /** ADR-007: every staff view of an SOS is written to the access log. */
    public function show(Request $request, string $id, HealthAccessLogger $logger): OperatorSosResource
    {
        $sos = self::authorized($request, 'audit', $id);
        self::log($logger, $request, $sos, 'sos', 'admin.sos.show');

        $resource = new OperatorSosResource($sos);
        $resource->detail = true;

        return $resource;
    }

    /** Only within the operator window (or a super admin's audit), only if a snapshot exists. Logged. */
    public function medical(Request $request, string $id, HealthAccessLogger $logger): JsonResponse
    {
        $sos = self::authorized($request, 'audit', $id);
        abort_if($sos->medical_snapshot === null, 404);
        self::log($logger, $request, $sos, 'sos_snapshot', 'admin.sos.medical');

        return response()->json(['data' => $sos->medical_snapshot]);
    }

    public function acknowledge(Request $request, string $id, ManageSos $action): OperatorSosResource
    {
        return new OperatorSosResource($action->acknowledge(self::user($request), self::authorized($request, 'operate', $id)));
    }

    public function note(SosRequestForm $request, string $id, ManageSos $action): JsonResponse
    {
        $note = $action->addNote(self::user($request), self::authorized($request, 'operate', $id), (string) $request->input('body'));

        return response()->json(['data' => ['id' => $note->id, 'created_at' => $note->created_at->toIso8601ZuluString()]], 201);
    }

    public function close(SosRequestForm $request, string $id, ManageSos $action): OperatorSosResource
    {
        $note = $request->input('note');

        return new OperatorSosResource($action->close(
            self::authorized($request, 'operate', $id),
            self::user($request),
            SosStatus::from((string) $request->input('outcome')),
            is_string($note) ? $note : null,
        ));
    }

    private static function authorized(Request $request, string $ability, string $id): SosRequest
    {
        $sos = SosRequest::query()->findOrFail($id);
        Gate::forUser(self::user($request))->authorize($ability, $sos);

        return $sos;
    }

    private static function log(HealthAccessLogger $logger, Request $request, SosRequest $sos, string $category, string $reason): void
    {
        if ($sos->user_id !== null) {   // detached records hold no personal data any more
            $logger->record(HealthAccessLogger::ACTOR_STAFF, self::user($request)->id, $sos->user_id, $category, 'read', $reason, $sos->id);
        }
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
