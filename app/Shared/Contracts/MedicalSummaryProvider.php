<?php

declare(strict_types=1);

namespace App\Shared\Contracts;

/**
 * The medical summary copied into an SOS snapshot (docs/api/sos.md §2, decision S3). Implemented
 * by the Health profile module, which logs the system read (ADR-007). The caller checks consent.
 */
interface MedicalSummaryProvider
{
    /**
     * @param  string  $reason  why it is read, for the access log (e.g. "sos_snapshot:{id}")
     * @return array<string, mixed>|null birth_year, sex, conditions, allergies, medications; null without a profile
     */
    public function summaryFor(string $userId, string $reason): ?array;
}
