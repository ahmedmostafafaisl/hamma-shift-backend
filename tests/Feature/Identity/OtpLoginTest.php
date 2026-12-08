<?php

declare(strict_types=1);

use App\Modules\Identity\Enums\OtpChannel;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Jobs\SendOtpCode;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\OtpCode;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserDevice;
use App\Shared\Queue\Queues;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(fn () => Queue::fake());

function requestOtp(string $phone = '+966501234567'): Illuminate\Testing\TestResponse
{
    return test()->postJson('/api/v1/app/auth/otp/request', ['phone' => $phone]);
}

function verifyOtp(array $body): Illuminate\Testing\TestResponse
{
    return test()->postJson('/api/v1/app/auth/otp/verify', $body + ['phone' => '+966501234567', 'device' => testDevice()]);
}

it('sends a code by SMS on the high queue and stores only hashes', function () {
    requestOtp()
        ->assertStatus(202)
        ->assertExactJson(['data' => ['expires_in' => 300, 'resend_after' => 60]]);

    Queue::assertPushedOn(Queues::HIGH, SendOtpCode::class, fn (SendOtpCode $job) => $job->channel === OtpChannel::Sms
        && $job->destination === '+966501234567');

    $row = OtpCode::query()->sole();
    expect($row->code_hash)->not->toBe(lastOtpCode())
        ->and($row->destination_hash)->not->toContain('966');
});

it('accepts Saudi national format and normalises it to E.164', function () {
    requestOtp('0501234567')->assertStatus(202);

    Queue::assertPushed(SendOtpCode::class, fn (SendOtpCode $job) => $job->destination === '+966501234567');
});

it('rejects an invalid phone number', function () {
    requestOtp('12')->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['details' => ['phone']]]);
});

it('refuses a resend during the cooldown with Retry-After', function () {
    requestOtp()->assertStatus(202);

    requestOtp()
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'OTP_RESEND_TOO_SOON')
        ->assertHeader('Retry-After');
});

it('signs up a new phone when terms are accepted', function () {
    requestOtp();

    $response = verifyOtp(['code' => lastOtpCode(), 'terms_accepted' => true])
        ->assertOk()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.is_new_user', true)
        ->assertJsonPath('data.user.phone', '+966501234567')
        ->assertJsonPath('data.user.phone_verified', true)
        ->assertJsonMissingPath('data.user.password');

    expect($response->json('data.token'))->toBeString()
        ->and($response->json('data.expires_at'))->toBeString();

    $user = User::query()->sole();
    expect($user->hasRole('user'))->toBeTrue()
        ->and(Consent::query()->where('user_id', $user->id)->where('purpose', Consent::TERMS_PRIVACY)->exists())->toBeTrue()
        ->and(UserDevice::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('refuses a new phone without accepted terms but keeps the code usable', function () {
    requestOtp();
    $code = lastOtpCode();

    verifyOtp(['code' => $code])->assertStatus(422)->assertJsonPath('error.code', 'TERMS_NOT_ACCEPTED');
    expect(User::query()->count())->toBe(0);

    verifyOtp(['code' => $code, 'terms_accepted' => true])->assertOk();
});

it('signs in an existing phone without asking for terms again', function () {
    User::factory()->create(['phone' => '+966501234567']);
    requestOtp();

    verifyOtp(['code' => lastOtpCode()])->assertOk()->assertJsonPath('data.is_new_user', false);
    expect(User::query()->count())->toBe(1);
});

it('uses a code only once', function () {
    User::factory()->create(['phone' => '+966501234567']);
    requestOtp();
    $code = lastOtpCode();

    verifyOtp(['code' => $code])->assertOk();
    verifyOtp(['code' => $code])->assertStatus(422)->assertJsonPath('error.code', 'OTP_INVALID');
});

it('locks the code after five wrong attempts', function () {
    User::factory()->create(['phone' => '+966501234567']);
    requestOtp();
    $code = lastOtpCode();
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, 4) as $_) {
        verifyOtp(['code' => $wrong])->assertJsonPath('error.code', 'OTP_INVALID');
    }
    verifyOtp(['code' => $wrong])->assertStatus(429)->assertJsonPath('error.code', 'OTP_TOO_MANY_ATTEMPTS');
    verifyOtp(['code' => $code])->assertStatus(429)->assertJsonPath('error.code', 'OTP_TOO_MANY_ATTEMPTS');
});

it('rejects an expired code', function () {
    User::factory()->create(['phone' => '+966501234567']);
    requestOtp();
    $code = lastOtpCode();

    $this->travel(301)->seconds();

    verifyOtp(['code' => $code])->assertStatus(422)->assertJsonPath('error.code', 'OTP_EXPIRED');
});

it('rejects a disabled account', function () {
    User::factory()->disabled()->create(['phone' => '+966501234567']);
    requestOtp();

    verifyOtp(['code' => lastOtpCode()])->assertStatus(403)->assertJsonPath('error.code', 'ACCOUNT_DISABLED');
});

it('requires the device object for app sign-in', function () {
    requestOtp();

    $this->postJson('/api/v1/app/auth/otp/verify', ['phone' => '+966501234567', 'code' => lastOtpCode(), 'terms_accepted' => true])
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => ['device']]]);
});

it('replaces the previous token when the same device signs in again', function () {
    $user = User::factory()->create(['phone' => '+966501234567']);

    requestOtp();
    $first = verifyOtp(['code' => lastOtpCode()])->json('data.token');

    $this->travel(61)->seconds();
    requestOtp();
    verifyOtp(['code' => lastOtpCode()])->assertOk();

    expect($user->tokens()->count())->toBe(1)
        ->and(UserDevice::query()->count())->toBe(1);

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/app/me', ['Authorization' => "Bearer {$first}"])->assertUnauthorized();
});

it('retires a long-inactive phone-only account and starts a fresh one (recycled number)', function () {
    $old = User::factory()->create(['phone' => '+966501234567', 'last_active_at' => now()->subDays(200)]);
    requestOtp();

    verifyOtp(['code' => lastOtpCode(), 'terms_accepted' => true])
        ->assertOk()
        ->assertJsonPath('data.is_new_user', true);

    $old->refresh();
    expect($old->phone)->toBeNull()
        ->and($old->status)->toBe(UserStatus::Disabled)
        ->and($old->previous_phone_hash)->toBeString()
        ->and(User::query()->where('phone', '+966501234567')->sole()->id)->not->toBe($old->id);
});

it('accepts the universal test code only when test mode is on outside production', function () {
    User::factory()->create(['phone' => '+966501234567']);
    config(['otp.test_mode' => true, 'otp.test_code' => '246810']);
    requestOtp();

    verifyOtp(['code' => '246810'])->assertOk();
});

it('ignores the test code when test mode is off', function () {
    User::factory()->create(['phone' => '+966501234567']);
    config(['otp.test_mode' => false, 'otp.test_code' => '246810']);
    requestOtp();
    $real = lastOtpCode();

    verifyOtp(['code' => $real === '246810' ? '135790' : '246810'])->assertJsonPath('error.code', 'OTP_INVALID');
});

it('answers in Arabic by default', function () {
    requestOtp();

    $this->postJson('/api/v1/app/auth/otp/request', ['phone' => '+966501234567'], ['Accept-Language' => ''])
        ->assertStatus(429)
        ->assertJsonPath('error.message', 'يرجى الانتظار قبل طلب رمز آخر.');
});
