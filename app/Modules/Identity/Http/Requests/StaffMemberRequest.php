<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Queries\StaffQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Requests on one staff member (/admin/staff/{staff}...). A user without a staff role is a 404;
 * the policy ability depends on the route (two-factor reset or update).
 */
final class StaffMemberRequest extends FormRequest
{
    private ?User $staffMember = null;

    public function authorize(): bool
    {
        $ability = $this->routeIs('*.two-factor.reset') ? 'resetTwoFactor' : 'update';

        return $this->user()?->can($ability, $this->staff()) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        if (! $this->routeIs('*.update')) {
            return [];
        }

        return [
            'name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'roles' => ['sometimes', 'array', 'min:1'],
            'roles.*' => ['required', 'string', 'distinct', Rule::in(User::STAFF_ROLES)],
            'status' => ['sometimes', 'string', Rule::in([UserStatus::Active->value, UserStatus::Disabled->value])],
        ];
    }

    public function staff(): User
    {
        return $this->staffMember ??= app(StaffQuery::class)->find((string) $this->route('staff'));
    }

    public function actor(): User
    {
        /** @var User $actor */
        $actor = $this->user();

        return $actor;
    }
}
