<?php

declare(strict_types=1);

namespace App\Modules\Identity\Data;

use App\Modules\Identity\Enums\DevicePlatform;

/** The `device` object Flutter sends on every login (ADR-003). */
final readonly class DeviceData
{
    public function __construct(
        public string $id,
        public DevicePlatform $platform,
        public ?string $name,
        public ?string $appVersion,
    ) {}

    /** @param  array{id: string, platform: string, name?: string|null, app_version?: string|null}  $input */
    public static function fromArray(array $input): self
    {
        return new self(
            $input['id'],
            DevicePlatform::from($input['platform']),
            $input['name'] ?? null,
            $input['app_version'] ?? null,
        );
    }
}
