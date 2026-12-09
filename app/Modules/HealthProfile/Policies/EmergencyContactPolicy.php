<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Policies;

use App\Modules\HealthProfile\Models\EmergencyContact;
use App\Modules\Identity\Models\User;
use Illuminate\Auth\Access\Response;

/** ADR-004 ownership: only the owner sees or changes a contact; others get a 404. */
final class EmergencyContactPolicy
{
    public function update(User $user, EmergencyContact $contact): Response
    {
        return $contact->ownerId() === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function delete(User $user, EmergencyContact $contact): Response
    {
        return $this->update($user, $contact);
    }
}
