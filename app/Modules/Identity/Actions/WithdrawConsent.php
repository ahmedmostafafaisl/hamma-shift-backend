<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Events\ConsentWithdrawn;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * DELETE /me/consents/{purpose} (ADR-007): the related data is deleted in the same transaction
 * by the listeners of ConsentWithdrawn. Withdrawing a consent that is not active does nothing.
 */
final class WithdrawConsent
{
    public function execute(User $user, ConsentPurpose $purpose): void
    {
        DB::transaction(function () use ($user, $purpose): void {
            $active = $user->activeConsent($purpose, lock: true);

            if ($active === null) {
                return;
            }

            $active->forceFill(['withdrawn_at' => now()])->save();

            event(new ConsentWithdrawn($user->id, $purpose));
        });
    }
}
