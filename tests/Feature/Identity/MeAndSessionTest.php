<?php

declare(strict_types=1);

use App\Modules\Identity\Data\DeviceData;
use App\Modules\Identity\Http\Middleware\EnsureSessionStampIsCurrent;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserDevice;
use App\Modules\Identity\Services\AuthenticationIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

/** Signs the user in on a device the way /auth/otp/verify does; returns the bearer token. */
function deviceToken(User $user, string $deviceId = 'device-0001-abcdef'): string
{
    $result = app(AuthenticationIssuer::class)->issue($user, request(), DeviceData::fromArray(testDevice($deviceId)), false);

    return (string) $result->token;
}

function asBearer(string $token, array $headers = []): array
{
    test()->app['auth']->forgetGuards();

    return ['Authorization' => "Bearer {$token}"] + $headers;
}

it('requires authentication', function () {
    $this->getJson('/api/v1/app/me')->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
    $this->postJson('/api/v1/app/auth/logout')->assertUnauthorized();
});

it('returns the signed-in user without secrets', function () {
    $user = User::factory()->withEmail('sara@example.com')->create();

    $this->getJson('/api/v1/app/me', asBearer(deviceToken($user)))
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.email', 'sara@example.com')
        ->assertJsonPath('data.has_password', true)
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.security_stamp')
        ->assertJsonMissingPath('data.two_factor_secret');
});

it('updates the name and language as typed', function () {
    $user = User::factory()->create();

    $this->patchJson('/api/v1/app/me', ['name' => '  محمد  ', 'preferred_locale' => 'en'], asBearer(deviceToken($user)))
        ->assertOk()
        ->assertJsonPath('data.preferred_locale', 'en');

    expect($user->fresh()?->preferred_locale)->toBe('en');

    $this->patchJson('/api/v1/app/me', ['preferred_locale' => 'fr'], asBearer(deviceToken($user)))->assertStatus(422);
});

it('answers in the user\'s language when the app sends no Accept-Language', function () {
    $user = User::factory()->create(['preferred_locale' => 'en']);

    $this->getJson('/api/v1/app/me', asBearer(deviceToken($user), ['Accept-Language' => '']))
        ->assertOk()
        ->assertHeader('Content-Language', 'en');
});

it('lists devices and flags the current one', function () {
    $user = User::factory()->create();
    deviceToken($user, 'device-other-123456');
    $token = deviceToken($user);

    $this->getJson('/api/v1/app/me/devices', asBearer($token))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonMissingPath('data.0.push_token');

    $current = collect($this->getJson('/api/v1/app/me/devices', asBearer($token))->json('data'))->where('is_current', true);
    expect($current)->toHaveCount(1);
});

it('revokes one of the user\'s own devices', function () {
    $user = User::factory()->create();
    $otherToken = deviceToken($user, 'device-other-123456');
    $token = deviceToken($user);
    $other = UserDevice::query()->where('device_id', 'device-other-123456')->sole();

    $this->deleteJson("/api/v1/app/me/devices/{$other->id}", [], asBearer($token))->assertNoContent();

    expect(UserDevice::query()->whereKey($other->id)->exists())->toBeFalse();
    $this->getJson('/api/v1/app/me', asBearer($otherToken))->assertUnauthorized();
});

it('answers 404 for another user\'s device', function () {
    $owner = User::factory()->create();
    deviceToken($owner, 'device-owner-123456');
    $device = UserDevice::query()->sole();

    $this->deleteJson("/api/v1/app/me/devices/{$device->id}", [], asBearer(deviceToken(User::factory()->create())))
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    expect(UserDevice::query()->whereKey($device->id)->exists())->toBeTrue();
});

it('logs out the current device only', function () {
    $user = User::factory()->create();
    $other = deviceToken($user, 'device-other-123456');
    $token = deviceToken($user);

    $this->postJson('/api/v1/app/auth/logout', [], asBearer($token))->assertNoContent();

    $this->getJson('/api/v1/app/me', asBearer($token))->assertUnauthorized();
    $this->getJson('/api/v1/app/me', asBearer($other))->assertOk();
});

it('logs out every device and rotates the security stamp', function () {
    $user = User::factory()->create();
    $other = deviceToken($user, 'device-other-123456');
    $token = deviceToken($user);
    $stamp = $user->security_stamp;

    $this->postJson('/api/v1/app/auth/logout-all', [], asBearer($token))->assertNoContent();

    expect($user->tokens()->count())->toBe(0)
        ->and(UserDevice::query()->count())->toBe(0)
        ->and($user->fresh()?->security_stamp)->not->toBe($stamp);
    $this->getJson('/api/v1/app/me', asBearer($other))->assertUnauthorized();
});

it('gives the website a session instead of a token', function () {
    $user = User::factory()->withEmail('sara@example.com')->create();

    $this->postJson('/api/v1/app/auth/login', ['email' => 'sara@example.com', 'password' => 'Password123'], [
        'Origin' => 'http://localhost:3000',
        'Referer' => 'http://localhost:3000/login',
    ])
        ->assertOk()
        ->assertJsonMissingPath('data.token')
        ->assertJsonPath('data.user.id', $user->id);

    expect(Auth::guard('web')->id())->toBe($user->id);
});

it('drops a website session whose security stamp is out of date', function () {
    $user = User::factory()->create();
    $session = app('session')->driver();
    $session->start();
    $request = Request::create('/api/v1/app/me');
    $request->setLaravelSession($session);

    Auth::guard('web')->login($user);
    $session->put(AuthenticationIssuer::SESSION_STAMP_KEY, $user->security_stamp);
    (new EnsureSessionStampIsCurrent)->handle($request, fn () => response('ok'));
    expect(Auth::guard('web')->check())->toBeTrue();

    $user->rotateSecurityStamp();
    (new EnsureSessionStampIsCurrent)->handle($request, fn () => response('ok'));
    expect(Auth::guard('web')->check())->toBeFalse();
});
