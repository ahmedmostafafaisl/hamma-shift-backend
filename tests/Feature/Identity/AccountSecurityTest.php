<?php

declare(strict_types=1);

use App\Modules\Identity\Enums\ContactKind;
use App\Modules\Identity\Enums\OtpChannel;
use App\Modules\Identity\Enums\OtpPurpose;
use App\Modules\Identity\Jobs\SendOtpCode;
use App\Modules\Identity\Jobs\SendSecurityNotice;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(fn () => Queue::fake());

it('requires authentication for account security endpoints', function (string $method, string $uri) {
    $this->json($method, $uri)->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
})->with([
    ['POST', '/api/v1/app/me/confirm'],
    ['POST', '/api/v1/app/me/confirm/otp'],
    ['POST', '/api/v1/app/me/phone'],
    ['POST', '/api/v1/app/me/email/verify'],
    ['DELETE', '/api/v1/app/me/phone'],
    ['PUT', '/api/v1/app/me/password'],
]);

describe('recent authentication (D3)', function () {
    it('counts a new token as recent, then asks for confirmation after 15 minutes', function () {
        $user = User::factory()->withEmail()->create();
        $token = deviceToken($user);

        $this->postJson('/api/v1/app/me/phone', ['phone' => '+966551112222'], asBearer($token))->assertStatus(202);

        $this->travel(16)->minutes();
        $this->postJson('/api/v1/app/me/phone', ['phone' => '+966551113333'], asBearer($token))
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'REAUTHENTICATION_REQUIRED');

        $this->postJson('/api/v1/app/me/confirm', ['password' => 'Password123'], asBearer($token))->assertNoContent();
        $this->postJson('/api/v1/app/me/phone', ['phone' => '+966551113333'], asBearer($token))->assertStatus(202);
    });

    it('rejects a wrong password', function () {
        $user = User::factory()->withEmail()->create();

        $this->postJson('/api/v1/app/me/confirm', ['password' => 'Wrong1234'], asBearer(deviceToken($user)))
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    });

    it('confirms with a code sent to the verified email', function () {
        $user = User::factory()->withEmail('sara@example.com')->create();
        $token = deviceToken($user);
        $this->travel(16)->minutes();

        $this->postJson('/api/v1/app/me/confirm/otp', [], asBearer($token))->assertStatus(202);
        Queue::assertPushed(SendOtpCode::class, fn (SendOtpCode $job) => $job->purpose === OtpPurpose::Confirm
            && $job->channel === OtpChannel::Email && $job->destination === 'sara@example.com');

        $this->postJson('/api/v1/app/me/confirm', ['code' => lastOtpCode()], asBearer($token))->assertNoContent();
        $this->deleteJson('/api/v1/app/me/email', [], asBearer($token))->assertOk();
    });

    it('confirms a phone-only account by SMS', function () {
        $user = User::factory()->create(['phone' => '+966501234567']);

        $this->postJson('/api/v1/app/me/confirm/otp', [], asBearer(deviceToken($user)))->assertStatus(202);

        Queue::assertPushed(SendOtpCode::class, fn (SendOtpCode $job) => $job->channel === OtpChannel::Sms
            && $job->destination === '+966501234567');
    });

    it('keeps the confirmation on the device that confirmed', function () {
        $user = User::factory()->withEmail()->create();
        $first = deviceToken($user, 'device-first-123456');
        $second = deviceToken($user, 'device-second-12345');
        $this->travel(16)->minutes();

        $this->postJson('/api/v1/app/me/confirm', ['password' => 'Password123'], asBearer($first))->assertNoContent();

        $this->putJson('/api/v1/app/me/password', ['password' => 'NewSecret99', 'password_confirmation' => 'NewSecret99'], asBearer($second))
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'REAUTHENTICATION_REQUIRED');
    });
});

describe('changing a phone or email', function () {
    it('changes the phone after verifying the new number', function () {
        $user = User::factory()->withEmail()->create(['phone' => '+966501234567']);
        $other = deviceToken($user, 'device-other-123456');
        $token = deviceToken($user);

        $this->postJson('/api/v1/app/me/phone', ['phone' => '0551112222'], asBearer($token))->assertStatus(202);
        Queue::assertPushed(SendOtpCode::class, fn (SendOtpCode $job) => $job->purpose === OtpPurpose::ChangePhone
            && $job->destination === '+966551112222');
        expect($user->fresh()?->phone)->toBe('+966501234567');

        $this->postJson('/api/v1/app/me/phone/verify', ['phone' => '+966551112222', 'code' => lastOtpCode()], asBearer($token))
            ->assertOk()
            ->assertJsonPath('data.phone', '+966551112222')
            ->assertJsonPath('data.phone_verified', true);

        Queue::assertPushed(SendSecurityNotice::class, fn (SendSecurityNotice $job) => $job->oldContact === '+966501234567'
            && $job->oldContactKind === ContactKind::Phone);
        $this->getJson('/api/v1/app/me', asBearer($other))->assertUnauthorized();
        $this->getJson('/api/v1/app/me', asBearer($token))->assertOk();
    });

    it('adds an email to a phone-only account without a notice', function () {
        $user = User::factory()->create();
        $token = deviceToken($user);

        $this->postJson('/api/v1/app/me/email', ['email' => 'New@Example.com'], asBearer($token))->assertStatus(202);
        $this->postJson('/api/v1/app/me/email/verify', ['email' => 'new@example.com', 'code' => lastOtpCode()], asBearer($token))
            ->assertOk()
            ->assertJsonPath('data.email', 'new@example.com')
            ->assertJsonPath('data.email_verified', true);

        Queue::assertNotPushed(SendSecurityNotice::class);
    });

    it('gives the same vague answer when the value belongs to another account', function () {
        User::factory()->withEmail('taken@example.com')->create();
        $user = User::factory()->create();

        $this->postJson('/api/v1/app/me/email', ['email' => 'taken@example.com'], asBearer(deviceToken($user)))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'CONTACT_UNAVAILABLE');
        Queue::assertNotPushed(SendOtpCode::class);
    });

    it('rejects a wrong code and a code sent for another purpose', function () {
        $user = User::factory()->withEmail()->create();
        $token = deviceToken($user);
        $this->postJson('/api/v1/app/me/phone', ['phone' => '+966551112222'], asBearer($token));
        $code = lastOtpCode();

        $this->postJson('/api/v1/app/me/email/verify', ['email' => 'x@example.com', 'code' => $code], asBearer($token))
            ->assertStatus(422)->assertJsonPath('error.code', 'OTP_INVALID');
        $this->postJson('/api/v1/app/me/phone/verify', ['phone' => '+966551112222', 'code' => $code === '000000' ? '111111' : '000000'], asBearer($token))
            ->assertStatus(422)->assertJsonPath('error.code', 'OTP_INVALID');
    });

    it('validates the new value', function () {
        $user = User::factory()->create();

        $this->postJson('/api/v1/app/me/phone', ['phone' => 'abc'], asBearer(deviceToken($user)))
            ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    });
});

describe('removing a contact', function () {
    it('removes the phone when a verified email remains', function () {
        $user = User::factory()->withEmail()->create();

        $this->deleteJson('/api/v1/app/me/phone', [], asBearer(deviceToken($user)))
            ->assertOk()
            ->assertJsonPath('data.phone', null);
    });

    it('refuses to remove the last verified contact', function () {
        $user = User::factory()->create();

        $this->deleteJson('/api/v1/app/me/phone', [], asBearer(deviceToken($user)))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'LAST_VERIFIED_CONTACT');
    });

    it('removes the password with the email', function () {
        $user = User::factory()->withEmail()->create();

        $this->deleteJson('/api/v1/app/me/email', [], asBearer(deviceToken($user)))
            ->assertOk()
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.has_password', false);
    });
});

describe('PUT /me/password', function () {
    it('needs a verified email', function () {
        $user = User::factory()->create();

        $this->putJson('/api/v1/app/me/password', ['password' => 'NewSecret99', 'password_confirmation' => 'NewSecret99'], asBearer(deviceToken($user)))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'EMAIL_REQUIRED_FOR_PASSWORD');
    });

    it('changes the password and signs out other devices', function () {
        $user = User::factory()->withEmail()->create();
        $other = deviceToken($user, 'device-other-123456');
        $token = deviceToken($user);

        $this->putJson('/api/v1/app/me/password', ['password' => 'NewSecret99', 'password_confirmation' => 'NewSecret99'], asBearer($token))
            ->assertNoContent();

        expect(Hash::check('NewSecret99', (string) $user->fresh()?->password))->toBeTrue();
        $this->getJson('/api/v1/app/me', asBearer($other))->assertUnauthorized();
        $this->getJson('/api/v1/app/me', asBearer($token))->assertOk();
    });

    it('validates the new password', function () {
        $user = User::factory()->withEmail()->create();

        $this->putJson('/api/v1/app/me/password', ['password' => 'short'], asBearer(deviceToken($user)))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    });
});
