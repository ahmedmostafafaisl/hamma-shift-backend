<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Jobs\EraseAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\IdentityEraser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * ADR-007 backups (DL6): after any restore, erase again every account in the deletion ledger that
 * the restore brought back. Run before the system goes live. Prints counts only.
 */
final class ReplayDeletionsCommand extends Command
{
    protected $signature = 'account:replay-deletions';

    protected $description = 'Erase again every account in the deletion ledger that exists after a backup restore';

    public function handle(IdentityEraser $identity): int
    {
        $erased = 0;

        DB::table('account_deletions')->orderBy('erased_at')->pluck('user_id')->chunk(500)->each(function ($ids) use ($identity, &$erased): void {
            foreach (User::query()->whereKey($ids->all())->pluck('id') as $id) {
                (new EraseAccount((string) $id, replay: true))->handle($identity);
                $erased++;
            }
        });

        $this->info("Accounts erased again: {$erased}");

        return self::SUCCESS;
    }
}
