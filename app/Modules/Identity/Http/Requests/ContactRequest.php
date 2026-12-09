<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Enums\ContactKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;

/** /me/phone and /me/email requests; the route default `contact` sets the kind. */
final class ContactRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->routeIs('*.destroy')) {
            return [];
        }

        $rules = $this->kind() === ContactKind::Phone
            ? ['phone' => ['required', 'string', 'max:20', 'phone:INTERNATIONAL,SA']]
            : ['email' => ['required', 'string', 'email:rfc', 'max:191']];

        if ($this->routeIs('*.verify')) {
            $rules['code'] = ['required', 'string', 'digits:6'];
        }

        return $rules;
    }

    public function kind(): ContactKind
    {
        $route = $this->route();
        $kind = $route instanceof Route ? ($route->defaults['contact'] ?? null) : null;

        return ContactKind::from(is_string($kind) ? $kind : '');
    }

    public function value(): string
    {
        return (string) $this->string($this->kind()->column());
    }
}
