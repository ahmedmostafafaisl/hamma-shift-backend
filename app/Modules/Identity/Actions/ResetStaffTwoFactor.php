<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Mail\SecurityNoticeMail;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\StaffAudit;
use App\Modules\Identity\Services\StaffRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * POST /admin/staff/{id}/two-factor/reset (ADR-003): clears 2FA so the person enrols again at the
 * next login. Their dashboard sessions end; the reset is audited and they are told by email.
 */
final readonly class ResetStaffTwoFactor
{
    public function __construct(
        private StaffRules $rules,
        private StaffAudit $audit,
    ) {}

    public function execute(User $actor, User $staff): void
    {
        $this->rules->ensureMayTouch($actor, $staff, []);

        DB::transaction(function () use ($actor, $staff): void {
            $staff->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();
            $staff->rotateSecurityStamp();
            $this->audit->record($actor, $staff, 'staff.two_factor_reset');
        });

        if ($staff->email !== null) {
            Mail::to($staff->email)->locale($staff->preferredLocale())->queue(new SecurityNoticeMail(
                'identity::messages.two_factor_reset_subject',
                'identity::messages.two_factor_reset_body',
            ));
        }
    }
}
