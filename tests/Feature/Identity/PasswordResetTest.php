<?php

declare(strict_types=1);

use App\Modules\Identity\Enums\OtpChannel;
use App\Modules\Identity\Jobs\SendOtpCode;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(fn () => Queue::fake());

it('answers 202 for an unknown email without sending anything', function () {
    $this->postJson('/api/v1/app/auth/password/forgot', ['email' => 'nobody@example.com'])->assertStatus(202);

    Queue::assertNotPushed(SendOtpCode::class);
});

it('sends a reset code by email or by SMS to an account with a verified email', function () {
    User::factory()->withEmail('sara@example.com')->create(['phone' => '+966551234567']);

    $this->postJson('/api/v1/app/auth/password/forgot', ['email' => 'sara@example.com'])->assertStatus(202);
    Queue::assertPushed(SendOtpCode::class, fn (SendOtpCode $job) => $job->channel === OtpChannel::Email);

    $this->postJson('/api/v1/app/auth/password/forgot', ['phone' => '0551234567'])->assertStatus(202);
    Queue::assertPushed(SendOtpCode::class, fn (SendOtpCode $job) => $job->channel === OtpChannel::Sms);
});

it('does not send a reset code to a phone-only account', function () {
    User::factory()->create(['phone' => '+966551234567']);

    $this->postJson('/api/v1/app/auth/password/forgot', ['phone' => '+966551234567'])->assertStatus(202);

    Queue::assertNotPushed(SendOtpCode::class);
});

it('requires exactly one of email or phone', function () {
    $this->postJson('/api/v1/app/auth/password/forgot', [])->assertStatus(422);
    $this->postJson('/api/v1/app/auth/password/forgot', ['email' => 'a@example.com', 'phone' => '+966551234567'])->assertStatus(422);
});

it('resets the password and signs out every device', function () {
    $user = User::factory()->withEmail('sara@example.com')->create();
    $user->createToken('device:android');
    $stamp = $user->security_stamp;

    $this->postJson('/api/v1/app/auth/password/forgot', ['email' => 'sara@example.com']);

    $this->postJson('/api/v1/app/auth/password/reset', [
        'email' => 'sara@example.com',
        'code' => lastOtpCode(),
        'password' => 'NewSecret99',
        'password_confirmation' => 'NewSecret99',
    ])->assertNoContent();

    $user->refresh();
    expect(Hash::check('NewSecret99', (string) $user->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0)
        ->and($user->security_stamp)->not->toBe($stamp);
});

it('rejects a wrong reset code', function () {
    User::factory()->withEmail('sara@example.com')->create();
    $this->postJson('/api/v1/app/auth/password/forgot', ['email' => 'sara@example.com']);
    $wrong = lastOtpCode() === '000000' ? '111111' : '000000';

    $this->postJson('/api/v1/app/auth/password/reset', [
        'email' => 'sara@example.com', 'code' => $wrong, 'password' => 'NewSecret99', 'password_confirmation' => 'NewSecret99',
    ])->assertStatus(422)->assertJsonPath('error.code', 'OTP_INVALID');
});
