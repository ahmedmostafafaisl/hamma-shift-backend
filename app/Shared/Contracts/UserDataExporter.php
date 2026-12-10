<?php

declare(strict_types=1);

namespace App\Shared\Contracts;

/**
 * ADR-007 data export (decision DL7): each module with user data gives its own section of the
 * user's export. Register implementations with UserDataExporter::TAG. Only the user's own data;
 * a module that reads health data for it writes the access log (`export`).
 */
interface UserDataExporter
{
    public const TAG = 'user-data-exporters';

    /** The section name in the export file, e.g. "diary". */
    public function section(): string;

    /** @return array<string, mixed> */
    public function export(string $userId): array;
}
