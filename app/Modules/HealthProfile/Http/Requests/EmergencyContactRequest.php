<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Http\Requests;

use App\Modules\HealthProfile\Enums\Relationship;
use App\Modules\HealthProfile\Models\EmergencyContact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST, all fields required) or edit (PATCH, any field) an emergency contact. */
final class EmergencyContactRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:120'],
            'phone' => [$required, 'string', 'max:20', 'phone:INTERNATIONAL,SA'],
            'relationship' => [$required, Rule::enum(Relationship::class)],
            'position' => ['sometimes', 'integer', 'between:1,'.EmergencyContact::MAX_PER_USER],
        ];
    }
}
