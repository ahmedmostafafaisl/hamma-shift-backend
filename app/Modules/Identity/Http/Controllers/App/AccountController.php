<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\App;

use App\Modules\Identity\Actions\CancelAccountDeletion;
use App\Modules\Identity\Actions\RequestAccountDeletion;
use App\Modules\Identity\Actions\RequestDataExport;
use App\Modules\Identity\Http\Requests\CancelDeletionRequest;
use App\Modules\Identity\Http\Resources\LoginResource;
use App\Modules\Identity\Models\DataExport;
use App\Modules\Identity\Models\User;
use App\Shared\Health\HealthEncrypter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/** docs/api/account-deletion.md: deleting the account and exporting its data. */
final class AccountController
{
    public function requestDeletion(Request $request, RequestAccountDeletion $action): JsonResponse
    {
        $user = $action->execute(self::user($request), $request);

        return response()->json(['data' => ['deletion_at' => $user->deletion_due_at?->toIso8601ZuluString()]], 202);
    }

    public function cancelDeletion(CancelDeletionRequest $request, CancelAccountDeletion $action): JsonResponse
    {
        return (new LoginResource($action->execute((string) $request->string('cancel_token'), $request->device(), $request)))->response();
    }

    public function requestExport(Request $request, RequestDataExport $action): JsonResponse
    {
        return response()->json(['data' => self::exportData($action->execute(self::user($request), $request))], 202);
    }

    public function exports(Request $request): JsonResponse
    {
        $exports = DataExport::query()->where('user_id', self::user($request)->id)->latest('id')->limit(10)->get();

        return response()->json(['data' => $exports->map(fn (DataExport $e): array => self::exportData($e))->all()]);
    }

    /** DL9: a signed link and the owner's own sign-in; the file is decrypted only here. */
    public function download(Request $request, string $id, HealthEncrypter $encrypter): Response
    {
        $export = DataExport::query()->findOrFail($id);
        Gate::forUser(self::user($request))->authorize('download', $export);
        abort_unless($export->status === 'ready' && $export->file_path !== null && $export->expires_at?->isFuture() === true, 404);

        $content = $encrypter->decrypt((string) Storage::disk(DataExport::DISK)->get($export->file_path));

        return response($content, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="hamma-shift-data-'.$export->created_at->format('Y-m-d').'.json"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** @return array<string, mixed> */
    private static function exportData(DataExport $export): array
    {
        $ready = $export->status === 'ready' && $export->expires_at !== null;

        return [
            'id' => $export->id,
            'status' => $export->status,
            'created_at' => $export->created_at->toIso8601ZuluString(),
            'ready_at' => $export->ready_at?->toIso8601ZuluString(),
            'expires_at' => $export->expires_at?->toIso8601ZuluString(),
            'download_url' => $ready ? URL::temporarySignedRoute('app.identity.me.exports.download', $export->expires_at, ['id' => $export->id]) : null,
        ];
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
