<?php

declare(strict_types=1);

use App\Modules\Identity\Enums\OtpChannel;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Jobs\SendOtpCode;
use App\Modules\Identity\Mail\RegistrationAttemptMail;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Mail::fake();
});

function registerEmail(array $overrides = []): Illuminate\Testing\TestResponse
{
    return test()->postJson('/api/v1/app/auth/register', $overrides + [
        'name' => 'أحمد',
        'email' => 'Ahmed@Example.com',
        'password' => 'Secret123',
        'password_confirmation' => 'Secret123',
        'terms_accepted' => true,
        'locale' => 'ar',
    ]);
}

it('registers a pending account and emails a verification code', function () {
    registerEmail()
        ->assertStatus(202)
        ->assertExactJson(['data' => ['verification_required' => true, 'expires_in' => 900]]);

    $user = User::query()->sole();
    expect($user->email)->toBe('ahmed@example.com')
        ->and($user->name)->toBe('أحمد')
        ->and($user->status)->toBe(UserStatus::PendingVerification)
        ->and($user->password)->not->toBe('Secret123');

    Queue::assertPushed(SendOtpCode::class, fn (SendOtpCode $job) => $job->channel === OtpChannel::Email
        && $job->destination === 'ahmed@example.com');
});

it('gives the same answer for an existing verified email and warns its owner (D2)', function () {
    $owner = User::factory()->withEmail('ahmed@example.com')->create();

    registerEmail()
        ->assertStatus(202)
        ->assertExactJson(['data' => ['verification_required' => true, 'expires_in' => 900]]);

    expect(User::query()->count())->toBe(1)
        ->and($owner->fresh()?->name)->toBe($owner->name);
    Queue::assertNotPushed(SendOtpCode::class);
    Mail::assertQueued(RegistrationAttemptMail::class, fn ($mail) => $mail->hasTo('ahmed@example.com'));
});

it('requires terms, a name and a strong confirmed password', function () {
    registerEmail(['terms_accepted' => false])->assertStatus(422)->assertJsonPath('error.code', 'TERMS_NOT_ACCEPTED');

    registerEmail(['name' => '', 'password' => 'short', 'password_confirmation' => 'other'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['details' => ['name', 'password']]]);
});

it('verifies the email and signs the user in', function () {
    registerEmail();

    $this->postJson('/api/v1/app/auth/email/verify', [
        'email' => 'ahmed@example.com', 'code' => lastOtpCode(), 'device' => testDevice(),
    ])
        ->assertOk()
        ->assertJsonPath('data.is_new_user', true)
        ->assertJsonPath('data.user.email_verified', true)
        ->assertJsonPath('data.user.has_password', true);

    expect(User::query()->sole()->status)->toBe(UserStatus::Active);
});

it('rejects a wrong verification code', function () {
    registerEmail();
    $wrong = lastOtpCode() === '000000' ? '111111' : '000000';

    $this->postJson('/api/v1/app/auth/email/verify', ['email' => 'ahmed@example.com', 'code' => $wrong, 'device' => testDevice()])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'OTP_INVALID');
});

it('resends a code only to pending sign-ups, with the same answer for others', function () {
    $this->postJson('/api/v1/app/auth/email/resend', ['email' => 'nobody@example.com'])->assertStatus(202);
    Queue::assertNotPushed(SendOtpCode::class);

    User::factory()->pendingEmail('pending@example.com')->create();
    $this->postJson('/api/v1/app/auth/email/resend', ['email' => 'pending@example.com'])->assertStatus(202);
    Queue::assertPushed(SendOtpCode::class);
});

function login(string $email, string $password = 'Password123'): Illuminate\Testing\TestResponse
{
    return test()->postJson('/api/v1/app/auth/login', ['email' => $email, 'password' => $password, 'device' => testDevice()]);
}

describe('password login', function () {
    it('signs in with a verified email and password', function () {
        User::factory()->withEmail('sara@example.com')->create();

        login('SARA@example.com')->assertOk()->assertJsonPath('data.is_new_user', false)->assertJsonPath('data.token_type', 'Bearer');
    });

    it('gives the same error for a wrong password and an unknown email', function () {
        User::factory()->withEmail('sara@example.com')->create();

        login('sara@example.com', 'Wrong1234')->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
        login('nobody@example.com')->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    });

    it('refuses unverified and disabled accounts only after a correct password', function () {
        User::factory()->pendingEmail('pending@example.com')->create();
        User::factory()->withEmail('off@example.com')->disabled()->create();

        login('pending@example.com')->assertStatus(403)->assertJsonPath('error.code', 'EMAIL_NOT_VERIFIED');
        login('off@example.com')->assertStatus(403)->assertJsonPath('error.code', 'ACCOUNT_DISABLED');
        login('off@example.com', 'Wrong1234')->assertStatus(401);
    });

    it('rate-limits repeated wrong passwords', function () {
        User::factory()->withEmail('sara@example.com')->create();

        foreach (range(1, 5) as $_) {
            login('sara@example.com', 'Wrong1234')->assertStatus(401);
        }

        login('sara@example.com')->assertStatus(429)->assertJsonPath('error.code', 'RATE_LIMITED')->assertHeader('Retry-After');
    });
});
