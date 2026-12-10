<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\ExportTooSoonException;
use App\Modules\Identity\Jobs\BuildDataExport;
use App\Modules\Identity\Models\DataExport;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\RecentAuthentication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** POST /me/exports (DL8, DL10): one a day, after a recent confirmation; built on `low`. */
final readonly class RequestDataExport
{
    public function __construct(private RecentAuthentication $recent) {}

    public function execute(User $user, Request $request): DataExport
    {
        $this->recent->ensureRecent($request);

        return DB::transaction(function () use ($user): DataExport {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            if (DataExport::query()->where('user_id', $user->id)->where('created_at', '>', now()->subDay())->exists()) {
                throw new ExportTooSoonException;
            }

            $export = DataExport::query()->create(['user_id' => $user->id, 'status' => 'queued']);
            BuildDataExport::dispatch($export->id)->afterCommit();

            return $export;
        });
    }
}
