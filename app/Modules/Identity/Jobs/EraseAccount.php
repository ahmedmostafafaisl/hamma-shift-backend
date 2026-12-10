<?php

declare(strict_types=1);

namespace App\Modules\Identity\Jobs;

use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\IdentityEraser;
use App\Shared\Contracts\UserDataEraser;
use App\Shared\Queue\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ADR-007 account erasure (docs/api/account-deletion.md §1, DL4): every module eraser, then
 * Identity's, then the user row, then the ledger. Every step is idempotent, so a retry starts
 * again from the top. `$replay` is used by the ledger replay after a backup restore.
 */
final class EraseAccount implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $userId,
        public readonly bool $replay = false,
    ) {
        $this->onQueue(Queues::LOW);
    }

    public function handle(IdentityEraser $identity): void
    {
        $user = User::query()->find($this->userId);

        // Cancelled in the meantime (or never due): leave it alone. A replay erases whatever exists.
        if (! $this->replay && ($user === null || $user->status !== UserStatus::PendingDeletion || $user->deletion_due_at?->isFuture() !== false)) {
            return;
        }

        /** @var iterable<UserDataEraser> $erasers */
        $erasers = app()->tagged(UserDataEraser::TAG);

        foreach ($erasers as $eraser) {
            $eraser->erase($this->userId);
        }

        $identity->erase($this->userId);

        DB::transaction(function () use ($user): void {
            User::query()->whereKey($this->userId)->delete();

            DB::table('account_deletions')->insertOrIgnore([
                'user_id' => $this->userId,
                'requested_at' => $user?->deletion_requested_at,
                'erased_at' => now(),
            ]);
        });

        Log::info('Account erased', ['user_id' => $this->userId, 'replay' => $this->replay]);
    }
}
