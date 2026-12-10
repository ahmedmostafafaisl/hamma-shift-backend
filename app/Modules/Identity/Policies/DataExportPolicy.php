<?php

declare(strict_types=1);

namespace App\Modules\Identity\Policies;

use App\Modules\Identity\Models\DataExport;
use App\Modules\Identity\Models\User;
use Illuminate\Auth\Access\Response;

/** ADR-004: an export belongs to its owner only (super admins included: 404). */
final class DataExportPolicy
{
    public function download(User $user, DataExport $export): Response
    {
        return $export->ownerId() === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
