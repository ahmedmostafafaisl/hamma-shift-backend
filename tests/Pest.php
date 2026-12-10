<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\GrantConsent;
use App\Modules\Identity\Data\DeviceData;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Jobs\SendOtpCode;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\AuthenticationIssuer;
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

/** Signs the user in on a device the way /auth/otp/verify does; returns the bearer token. */
function deviceToken(User $user, string $deviceId = 'device-0001-abcdef'): string
{
    $result = app(AuthenticationIssuer::class)->issue($user, request(), DeviceData::fromArray(testDevice($deviceId)), false);

    return (string) $result->token;
}

/**
 * Bearer headers. Resets cached guards first: the test app is reused between requests.
 *
 * @param  array<string, string>  $headers
 * @return array<string, string>
 */
function asBearer(string $token, array $headers = []): array
{
    app('auth')->forgetGuards();

    return ['Authorization' => "Bearer {$token}"] + $headers;
}

/** Records an active consent the way PUT /me/consents/{purpose} does. */
function grantConsent(User $user, ConsentPurpose $purpose): void
{
    app(GrantConsent::class)->execute($user, $purpose, $purpose->currentVersion(), 'app');
}

require_once __DIR__.'/Support/Geography.php';
require_once __DIR__.'/Support/Outlets.php';
require_once __DIR__.'/Support/Nutrition.php';
require_once __DIR__.'/Support/Diary.php';
require_once __DIR__.'/Support/Sos.php';
