<?php

declare(strict_types=1);

use App\Modules\Identity\Jobs\SendOtpCode;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/*
 * Feature tests boot the full Laravel application.
 * Unit and Arch tests stay framework-free and fast.
 * RefreshDatabase is opted into per file, never globally (some smoke tests run DDL).
 */
pest()->extend(TestCase::class)->in('Feature');

/*
 * Identity helpers (Step 3.3a).
 */

/** @return array{id: string, platform: string, name: string, app_version: string} */
function testDevice(string $id = 'device-0001-abcdef'): array
{
    return ['id' => $id, 'platform' => 'android', 'name' => 'Pixel 8', 'app_version' => '1.0.0'];
}

/** The plain code of the last queued OTP delivery (needs Queue::fake()). */
function lastOtpCode(): string
{
    $job = Queue::pushed(SendOtpCode::class)->last();

    expect($job)->not->toBeNull('No OTP delivery was queued.');

    return $job->code;
}
