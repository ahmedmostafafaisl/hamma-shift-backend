<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\DataExport;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserDevice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Identity's part of account erasure (docs/api/account-deletion.md §1, step 2): devices and
 * tokens, website sessions, idempotency records and export files. The user row itself and the
 * ledger are handled by EraseAccount last. Consent history stays, by ULID (DL5). Idempotent.
 */
final class IdentityEraser
{
    public function erase(string $userId): void
    {
        $user = User::query()->find($userId);
        $user?->tokens()->delete();

        UserDevice::query()->where('user_id', $userId)->delete();
        DB::table('sessions')->where('user_id', $userId)->delete();
        DB::table('idempotency_keys')->where('owner', 'user:'.$userId)->delete();

        DataExport::query()->where('user_id', $userId)->each(function (DataExport $export): void {
            if ($export->file_path !== null) {
                Storage::disk(DataExport::DISK)->delete($export->file_path);
            }

            $export->delete();
        });
    }
}
