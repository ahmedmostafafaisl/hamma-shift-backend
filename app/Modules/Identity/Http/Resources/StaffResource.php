<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Dashboard view of a staff member (design §5). Permissions are included for the signed-in staff
 * member (/admin/me); StaffSummaryResource leaves them out (staff list and changes).
 *
 * @mixin User
 */
final class StaffResource extends JsonResource
{
    private bool $withPermissions = true;

    public static function summary(User $user): self
    {
        $resource = new self($user);
        $resource->withPermissions = false;

        return $resource;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $data = (new UserResource($this->resource))->toArray($request) + [
            'status' => $this->status->value,
            'roles' => array_values(array_intersect($this->getRoleNames()->all(), User::STAFF_ROLES)),
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
        ];

        if ($this->withPermissions) {
            $data['permissions'] = $this->getAllPermissions()->pluck('name')->sort()->values()->all();
        }

        return $data;
    }
}
