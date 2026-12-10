<?php

declare(strict_types=1);

use App\Modules\Activity\Models\ActivityDay;
use App\Modules\Diary\Models\DiaryEntry;
use App\Modules\HealthProfile\Models\EmergencyContact;
use App\Modules\HealthProfile\Models\HealthProfile;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Jobs\EraseAccount;
use App\Modules\Identity\Jobs\ErasePendingAccounts;
use App\Modules\Identity\Jobs\SendAccountNotice;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserDevice;
use App\Modules\Identity\Services\IdentityEraser;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sos\Models\SosRequest;
use App\Shared\Contracts\UserDataEraser;
use App\Shared\Contracts\UserDataExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

uses(RefreshDatabase::class);

/** Opens the 15-minute confirmation window (POST /me/confirm) with the account password. */
function confirmed(TestCase $test, User $user, string $token): void
{
    $user->forceFill(['password' => 'Secret-password-1'])->save();
    $test->postJson('/api/v1/app/me/confirm', ['password' => 'Secret-password-1'], asBearer($token))->assertNoContent();
}

it('needs a recent confirmation, refuses staff, signs out everywhere and sends a notice', function () {
    $this->freezeTime();
    Queue::fake([SendAccountNotice::class]);
    $user = User::factory()->create(['email' => 'aisha@example.com', 'email_verified_at' => now()]);
    $token = deviceToken($user);
    $this->travel(16)->minutes();   // a fresh sign-in counts as a recent confirmation

    $this->postJson('/api/v1/app/me/deletion', [], asBearer($token))->assertForbidden()->assertJsonPath('error.code', 'REAUTHENTICATION_REQUIRED');

    confirmed($this, $user, $token);
    $this->postJson('/api/v1/app/me/deletion', [], asBearer($token))
        ->assertStatus(202)
        ->assertJsonPath('data.deletion_at', now()->addDays(14)->toIso8601ZuluString());

    $user->refresh();
    expect($user->status)->toBe(UserStatus::PendingDeletion)
        ->and(UserDevice::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and($user->tokens()->count())->toBe(0);
    Queue::assertPushed(SendAccountNotice::class, fn ($job) => $job->notice === 'deletion_requested'
        && ($user->phone !== null ? $job->phone === $user->phone && $job->email === null : $job->email === 'aisha@example.com'));

    app('auth')->forgetGuards();
    $this->getJson('/api/v1/app/me', asBearer($token))->assertUnauthorized();

    $staff = User::factory()->create(['email' => 'staff@example.com', 'email_verified_at' => now()]);
    $staff->syncRoles(['user', 'content_editor']);
    $staffToken = deviceToken($staff);
    confirmed($this, $staff, $staffToken);
    $this->postJson('/api/v1/app/me/deletion', [], asBearer($staffToken))->assertForbidden()->assertJsonPath('error.code', 'STAFF_ACCOUNT');
});

it('answers sign-in during the grace period with a cancel token that reactivates the account once', function () {
    Queue::fake([SendAccountNotice::class]);
    $user = User::factory()->create(['email' => 'omar@example.com', 'email_verified_at' => now(), 'password' => 'Secret-password-1']);
    $user->forceFill(['status' => UserStatus::PendingDeletion, 'deletion_requested_at' => now(), 'deletion_due_at' => now()->addDays(14)])->save();

    $response = $this->postJson('/api/v1/app/auth/login', ['email' => 'omar@example.com', 'password' => 'Secret-password-1', 'device' => testDevice()])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'ACCOUNT_DELETION_PENDING')
        ->assertJsonPath('error.details.deletion_at', $user->deletion_due_at?->toIso8601ZuluString());
    $cancel = (string) $response->json('error.details.cancel_token');

    $this->postJson('/api/v1/app/auth/login', ['email' => 'omar@example.com', 'password' => 'wrong-password', 'device' => testDevice()])
        ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');   // the state is only revealed after a correct password

    $this->postJson('/api/v1/app/auth/deletion/cancel', ['cancel_token' => $cancel, 'device' => testDevice()])
        ->assertOk()->assertJsonStructure(['data' => ['token', 'user']]);
    expect($user->refresh()->status)->toBe(UserStatus::Active)->and($user->deletion_due_at)->toBeNull();
    Queue::assertPushed(SendAccountNotice::class, fn ($job) => $job->notice === 'deletion_cancelled');

    $this->postJson('/api/v1/app/auth/deletion/cancel', ['cancel_token' => $cancel, 'device' => testDevice()])
        ->assertUnauthorized()->assertJsonPath('error.code', 'CANCEL_TOKEN_INVALID');
});

it('expires the cancel token after 15 minutes and works for OTP sign-in too', function () {
    $user = User::factory()->create(['phone' => '+966511111111']);
    $user->forceFill(['status' => UserStatus::PendingDeletion, 'deletion_due_at' => now()->addDays(14)])->save();

    Queue::fake();
    $this->postJson('/api/v1/app/auth/otp/request', ['phone' => '+966511111111'])->assertStatus(202);
    $cancel = $this->postJson('/api/v1/app/auth/otp/verify', ['phone' => '+966511111111', 'code' => lastOtpCode(), 'device' => testDevice()])
        ->assertStatus(409)->json('error.details.cancel_token');

    $this->travel(16)->minutes();
    $this->postJson('/api/v1/app/auth/deletion/cancel', ['cancel_token' => $cancel, 'device' => testDevice()])->assertUnauthorized();
    expect($user->refresh()->status)->toBe(UserStatus::PendingDeletion);
});

it('erases every module\'s data when the grace period ends, keeps what must stay, and records the ledger', function () {
    fakeSms();
    $user = sosUser(medical: true);
    $token = deviceToken($user);
    $this->postJson('/api/v1/app/me/sos', sosBody(), diaryHeaders($token))->assertCreated();
    $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'manual', 'name' => 'Dates', 'energy_kcal' => 70, 'meal' => 'iftar'], diaryHeaders($token))->assertCreated();
    $this->postJson('/api/v1/app/me/activity/sync', ['source' => 'apple_health', 'days' => [['date' => now('Asia/Riyadh')->toDateString(), 'steps' => 5000]]], diaryHeaders($token))->assertOk();
    $other = sosUser(contacts: false);

    $user->forceFill(['status' => UserStatus::PendingDeletion, 'deletion_requested_at' => now(), 'deletion_due_at' => now()->addDays(14)])->save();

    (new ErasePendingAccounts)->handle();   // not due yet
    expect(User::query()->find($user->id))->not->toBeNull();

    $this->travel(15)->days();
    (new ErasePendingAccounts)->handle();

    expect(User::query()->find($user->id))->toBeNull()
        ->and(HealthProfile::query()->find($user->id))->toBeNull()
        ->and(EmergencyContact::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(DiaryEntry::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(ActivityDay::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(Notification::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(UserDevice::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('idempotency_keys')->where('owner', 'user:'.$user->id)->count())->toBe(0)
        // kept: the SOS record without the person, the consent history by ULID, the ledger row
        ->and(SosRequest::query()->whereNull('user_id')->count())->toBe(1)
        ->and(Consent::query()->where('user_id', $user->id)->count())->toBeGreaterThan(0)
        ->and(DB::table('account_deletions')->where('user_id', $user->id)->exists())->toBeTrue()
        // nobody else touched
        ->and(User::query()->find($other->id))->not->toBeNull();

    // safe to run again
    (new EraseAccount($user->id))->handle(app(IdentityEraser::class));
    expect(DB::table('account_deletions')->count())->toBe(1);
});

it('leaves an account alone when the deletion was cancelled before the job ran', function () {
    $user = User::factory()->create();
    $user->forceFill(['status' => UserStatus::PendingDeletion, 'deletion_due_at' => now()->subMinute()])->save();
    $job = new EraseAccount($user->id);
    $user->forceFill(['status' => UserStatus::Active, 'deletion_due_at' => null])->save();

    $job->handle(app(IdentityEraser::class));

    expect(User::query()->find($user->id))->not->toBeNull()->and(DB::table('account_deletions')->count())->toBe(0);
});

it('erases restored accounts again from the ledger', function () {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::HealthProfile);
    HealthProfile::query()->create(['user_id' => $user->id, 'birth_year' => 1990]);
    DB::table('account_deletions')->insert(['user_id' => $user->id, 'requested_at' => now()->subDays(20), 'erased_at' => now()->subDays(6)]);

    $this->artisan('account:replay-deletions')->expectsOutputToContain('Accounts erased again: 1')->assertSuccessful();

    expect(User::query()->find($user->id))->toBeNull()->and(HealthProfile::query()->find($user->id))->toBeNull();
});

it('registers an eraser and an exporter for every module with user data', function () {
    $erasers = collect(app()->tagged(UserDataEraser::TAG))->map(fn ($e) => class_basename($e))->sort()->values()->all();
    $sections = collect(app()->tagged(UserDataExporter::TAG))->map(fn ($e) => $e->section())->sort()->values()->all();

    expect($erasers)->toBe(['ActivityEraser', 'DiaryEraser', 'HealthProfileEraser', 'NotificationsEraser', 'SosEraser'])
        ->and($sections)->toBe(['account', 'activity', 'diary', 'health_profile', 'notifications', 'sos']);
});
