<?php

declare(strict_types=1);

namespace App\Modules\Sos\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Sos\Models\SosRequest;
use Illuminate\Auth\Access\Response;

/**
 * ADR-004 / ADR-007. SosRequest is OwnedByUser, so super admins are not let through by Gate::before:
 * every rule is here. Anyone who may not see an SOS gets a 404.
 */
final class SosPolicy
{
    /** The user's own SOS (app endpoints). */
    public function own(User $user, SosRequest $sos): Response
    {
        return $sos->user_id !== null && $sos->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    /** Operators act on an SOS while it is active or closed less than 24 hours ago. */
    public function operate(User $user, SosRequest $sos): Response
    {
        return $user->checkPermissionTo('sos.manage') && $sos->withinOperatorWindow() ? Response::allow() : Response::denyAsNotFound();
    }

    /** Reading: operators within the window; super admins at any time, for audits (S11). */
    public function audit(User $user, SosRequest $sos): Response
    {
        return $user->hasRole('super_admin') ? Response::allow() : $this->operate($user, $sos);
    }

    /** The dashboard queue. */
    public function queue(User $user): bool
    {
        return $user->hasRole('super_admin') || $user->checkPermissionTo('sos.manage');
    }
}
