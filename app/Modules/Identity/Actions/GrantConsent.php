<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Exceptions\ConsentVersionOutdatedException;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * PUT /me/consents/{purpose} (ADR-007): records the version the user agreed to.
 * Granting the same version again changes nothing; a newer version replaces the old grant.
 */
final class GrantConsent
{
    public function execute(User $user, ConsentPurpose $purpose, string $policyVersion, string $channel): Consent
    {
        $current = $purpose->currentVersion();

        if ($policyVersion !== $current) {
            throw new ConsentVersionOutdatedException($current);
        }

        return DB::transaction(function () use ($user, $purpose, $current, $channel): Consent {
            $active = $user->activeConsent($purpose, lock: true);

            if ($active?->policy_version === $current) {
                return $active;
            }

            $active?->forceFill(['replaced_at' => now()])->save();

            return $user->consents()->create([
                'purpose' => $purpose->value,
                'policy_version' => $current,
                'granted_at' => now(),
                'channel' => $channel,
            ]);
        });
    }
}
