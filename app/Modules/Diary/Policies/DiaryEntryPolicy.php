<?php

declare(strict_types=1);

namespace App\Modules\Diary\Policies;

use App\Modules\Identity\Models\User;
use App\Shared\Contracts\OwnedByUser;
use Illuminate\Auth\Access\Response;

/** ADR-004 ownership for diary and water entries: only the owner; anyone else gets a 404. */
final class DiaryEntryPolicy
{
    public function view(User $user, OwnedByUser $entry): Response
    {
        return $entry->ownerId() === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, OwnedByUser $entry): Response
    {
        return $this->view($user, $entry);
    }

    public function delete(User $user, OwnedByUser $entry): Response
    {
        return $this->view($user, $entry);
    }
}
