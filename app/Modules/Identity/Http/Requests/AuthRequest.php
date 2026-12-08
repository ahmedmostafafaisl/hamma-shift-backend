<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Data\DeviceData;
use App\Modules\Identity\Enums\DevicePlatform;
use App\Shared\Http\Middleware\SetLocaleFromRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

/**
 * Base for sign-in requests (decision D1): Flutter must send a `device` object; the website
 * (a stateful first-party request) must not need one.
 */
abstract class AuthRequest extends FormRequest
{
    /** @return array<string, mixed> */
    protected function deviceRules(): array
    {
        return [
            'device' => [Rule::requiredIf(fn (): bool => ! $this->isStateful()), 'array:id,platform,name,app_version'],
            'device.id' => ['required_with:device', 'string', 'min:8', 'max:100'],
            'device.platform' => ['required_with:device', Rule::enum(DevicePlatform::class)],
            'device.name' => ['nullable', 'string', 'max:100'],
            'device.app_version' => ['nullable', 'string', 'max:20'],
        ];
    }

    /** @return array<string, mixed> */
    protected function localeRules(): array
    {
        return ['locale' => ['sometimes', 'string', Rule::in(SetLocaleFromRequest::SUPPORTED)]];
    }

    public function device(): ?DeviceData
    {
        $device = $this->validated('device');

        /** @var array{id: string, platform: string, name?: string|null, app_version?: string|null}|null $device */
        return is_array($device) ? DeviceData::fromArray($device) : null;
    }

    public function preferredLocale(): string
    {
        $locale = $this->validated('locale');

        return is_string($locale) ? $locale : app()->getLocale();
    }

    public function ipAddress(): string
    {
        return (string) $this->ip();
    }

    public function isStateful(): bool
    {
        return EnsureFrontendRequestsAreStateful::fromFrontend($this) && $this->hasSession();
    }
}
