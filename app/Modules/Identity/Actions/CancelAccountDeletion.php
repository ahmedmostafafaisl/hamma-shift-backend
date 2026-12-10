<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Data\DeviceData;
use App\Modules\Identity\Data\LoginResult;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Exceptions\CancelTokenInvalidException;
use App\Modules\Identity\Jobs\SendAccountNotice;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\AuthenticationIssuer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** POST /auth/deletion/cancel (DL2): a valid cancel token reactivates the account and signs in. */
final readonly class CancelAccountDeletion
{
    public function __construct(private AuthenticationIssuer $issuer) {}

    public function execute(string $token, ?DeviceData $device, Request $request): LoginResult
    {
        $user = DB::transaction(function () use ($token): User {
            $user = User::query()
                ->where('deletion_cancel_token', hash('sha256', $token))
                ->where('status', UserStatus::PendingDeletion->value)
                ->where('deletion_cancel_expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($user === null) {
                throw new CancelTokenInvalidException;
            }

            $user->forceFill([
                'status' => UserStatus::Active,
                'deletion_requested_at' => null,
                'deletion_due_at' => null,
                'deletion_cancel_token' => null,
                'deletion_cancel_expires_at' => null,
                'last_active_at' => now(),
            ])->save();

            return $user;
        });

        SendAccountNotice::dispatch($user->phone, $user->phone === null ? $user->email : null, 'deletion_cancelled', $user->preferredLocale());

        return $this->issuer->issue($user, $request, $device, false);
    }
}
