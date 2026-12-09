<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\StaffAudit;
use App\Modules\Identity\Services\StaffRules;
use App\Modules\Identity\Services\UserSessions;
use Illuminate\Support\Facades\DB;

/**
 * PATCH /admin/staff/{id}: name, staff roles (replaced as a set) and status.
 * Disabling signs the person out of every device and session.
 */
final readonly class UpdateStaff
{
    public function __construct(
        private StaffRules $rules,
        private StaffAudit $audit,
        private UserSessions $sessions,
    ) {}

    /** @param  array{name?: string|null, roles?: list<string>, status?: string}  $data */
    public function execute(User $actor, User $staff, array $data): User
    {
        $current = array_values(array_intersect($staff->getRoleNames()->all(), User::STAFF_ROLES));
        $roles = $data['roles'] ?? null;
        $added = $roles === null ? [] : array_values(array_diff($roles, $current));
        $removed = $roles === null ? [] : array_values(array_diff($current, $roles));
        $status = isset($data['status']) ? UserStatus::from($data['status']) : null;
        $disabling = $status === UserStatus::Disabled && $staff->status !== UserStatus::Disabled;

        if ($added !== [] || $removed !== [] || ($status !== null && $status !== $staff->status)) {
            $this->rules->ensureNotSelf($actor, $staff);
        }

        $this->rules->ensureMayTouch($actor, $staff, [...$added, ...$removed]);

        DB::transaction(function () use ($actor, $staff, $data, $roles, $added, $removed, $status, $disabling): void {
            if ($disabling || in_array('super_admin', $removed, true)) {
                $this->rules->ensureNotLastSuperAdmin($staff);
            }

            if (array_key_exists('name', $data)) {
                $staff->name = $data['name'];
            }

            if ($status !== null) {
                $staff->status = $status;
            }

            $staff->save();

            if ($roles !== null) {
                $staff->syncRoles(array_values(array_unique(['user', ...$roles])));
            }

            if ($disabling) {
                $this->sessions->revokeAll($staff);
            }

            $this->audit->record($actor, $staff, 'staff.updated', array_filter([
                'name_changed' => array_key_exists('name', $data) ? true : null,
                'roles_added' => $added,
                'roles_removed' => $removed,
                'status' => $status?->value,
            ], fn (mixed $value): bool => $value !== null && $value !== []));
        });

        return $staff->refresh();
    }
}
