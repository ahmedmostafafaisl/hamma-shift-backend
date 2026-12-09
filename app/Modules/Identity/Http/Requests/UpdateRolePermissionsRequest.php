<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Queries\RoleQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

final class UpdateRolePermissionsRequest extends FormRequest
{
    private ?Role $roleModel = null;

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->role()) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
        ];
    }

    public function role(): Role
    {
        return $this->roleModel ??= app(RoleQuery::class)->editable((string) $this->route('role'));
    }

    /** @return list<string> */
    public function permissions(): array
    {
        /** @var list<string> $permissions */
        $permissions = $this->validated('permissions');

        return $permissions;
    }
}
