<?php

declare(strict_types=1);

namespace App\Modules\Identity\Jobs;

use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Hourly (routes/console.php, DL4): one EraseAccount job per account whose grace period ended. */
final class ErasePendingAccounts implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        User::query()
            ->where('status', UserStatus::PendingDeletion->value)
            ->where('deletion_due_at', '<=', now())
            ->pluck('id')
            ->each(fn (string $id) => EraseAccount::dispatch($id));
    }
}
