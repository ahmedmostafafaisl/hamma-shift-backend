<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Exceptions\StaffAlreadyExistsException;
use App\Modules\Identity\Mail\StaffInvitationMail;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\ContactNormalizer;
use App\Modules\Identity\Services\StaffAudit;
use App\Modules\Identity\Services\StaffRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * POST /admin/staff: gives staff roles to the account with this email, creating it if needed,
 * and emails an invitation. Two-factor enrolment happens at the first dashboard login.
 *
 * A never-verified email sign-up loses its password: whoever registered it may not own the email.
 */
final readonly class CreateStaff
{
    public function __construct(
        private ContactNormalizer $contacts,
        private StaffRules $rules,
        private StaffAudit $audit,
    ) {}

    /** @param  list<string>  $roles */
    public function execute(User $actor, string $name, string $email, array $roles): User
    {
        $this->rules->ensureMayTouch($actor, null, $roles);
        $email = $this->contacts->email($email);

        $staff = DB::transaction(function () use ($actor, $name, $email, $roles): User {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();

            if ($user?->isStaff() === true) {
                throw new StaffAlreadyExistsException;
            }

            if ($user === null) {
                $user = User::query()->create([
                    'name' => $name,
                    'email' => $email,
                    'status' => UserStatus::Active,
                    'preferred_locale' => app()->getLocale(),
                ]);
            } elseif ($user->status === UserStatus::PendingVerification) {
                $user->forceFill(['status' => UserStatus::Active, 'password' => null, 'name' => $user->name ?? $name])->save();
            }

            $user->syncRoles(array_values(array_unique(['user', ...$roles])));
            $this->audit->record($actor, $user, 'staff.created', ['roles' => $roles]);

            return $user;
        });

        Mail::to($email)->locale($staff->preferredLocale())->queue(new StaffInvitationMail);

        return $staff;
    }
}
