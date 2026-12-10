<?php

declare(strict_types=1);

use App\Integrations\Push\FakePushSender;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserDevice;
use App\Modules\Notifications\Contracts\PushSender;
use App\Modules\Notifications\Enums\PushStatus;
use App\Modules\Notifications\Jobs\SendNotificationPush;
use App\Modules\Notifications\Models\Notification;
use App\Shared\Contracts\Notifier;
use App\Shared\Notifications\NotificationMessage;
use App\Shared\Security\ProductionConfigCheck;
use Illuminate\Config\Repository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

uses(RefreshDatabase::class);

function pushFake(): FakePushSender
{
    $sender = app(PushSender::class);
    expect($sender)->toBeInstanceOf(FakePushSender::class);

    return $sender;
}

function phoneWithToken(TestCase $test, User $user, string $deviceId, string $pushToken): string
{
    $token = deviceToken($user, $deviceId);
    $test->putJson('/api/v1/app/me/devices/current/push-token', ['push_token' => $pushToken], asBearer($token))->assertNoContent();

    return $token;
}

function securityNotice(User $user, bool $private = false): string
{
    return (string) app(Notifier::class)->notify($user->id, new NotificationMessage(
        category: 'account', type: 'test.notice',
        titleKey: 'identity::messages.notification_contact_changed_title',
        bodyKey: 'identity::messages.notice_phone_changed',
        private: $private,
    ));
}

it('pushes to every phone of the user in their language, with the badge', function () {
    $user = User::factory()->create(['preferred_locale' => 'en']);
    phoneWithToken($this, $user, 'phone-one-000001', str_repeat('a', 40));
    phoneWithToken($this, $user, 'phone-two-000002', str_repeat('b', 40));
    pushFake()->sent = [];
    Notification::query()->where('user_id', $user->id)->update(['read_at' => now()]);

    $id = securityNotice($user);

    $sent = pushFake()->sent;
    expect($sent)->toHaveCount(2)
        ->and($sent[0]->title)->toBe('Your account details changed')
        ->and($sent[0]->data['notification_id'])->toBe($id)
        ->and($sent[0]->data['badge'])->toBe('1')
        ->and(Notification::query()->findOrFail($id)->push_status)->toBe(PushStatus::Sent);
});

it('queues transactional pushes on the high queue', function () {
    Queue::fake();
    $user = User::factory()->create();

    securityNotice($user);

    Queue::assertPushedOn('high', SendNotificationPush::class);
});

it('keeps private details out of the push', function () {
    $user = User::factory()->create(['preferred_locale' => 'ar']);
    phoneWithToken($this, $user, 'phone-one-000001', str_repeat('a', 40));
    pushFake()->sent = [];

    securityNotice($user, private: true);

    expect(pushFake()->sent[0]->title)->toBe('همّة شفت')
        ->and(pushFake()->sent[0]->body)->toBe('لديك رسالة جديدة. افتح التطبيق لقراءتها.');
});

it('marks none without phones, forgets invalid tokens and records failures', function () {
    $user = User::factory()->create();
    expect(Notification::query()->findOrFail(securityNotice($user))->push_status)->toBe(PushStatus::None);

    phoneWithToken($this, $user, 'phone-one-000001', $bad = str_repeat('x', 40));
    pushFake()->invalidTokens = [$bad];
    $id = securityNotice($user);

    expect(Notification::query()->findOrFail($id)->push_status)->toBe(PushStatus::Failed)
        ->and(UserDevice::query()->where('device_id', 'phone-one-000001')->sole()->push_token)->toBeNull();
});

it('registers, moves and removes push tokens', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $shared = str_repeat('s', 64);

    $aliceToken = phoneWithToken($this, $alice, 'shared-phone-0001', $shared);
    phoneWithToken($this, $bob, 'shared-phone-0001', $shared);

    expect(UserDevice::query()->where('user_id', $alice->id)->sole()->push_token)->toBeNull()
        ->and(UserDevice::query()->where('user_id', $bob->id)->sole()->push_token)->toBe($shared);

    // stored encrypted
    $raw = DB::table('user_devices')->where('user_id', $bob->id)->value('push_token');
    expect($raw)->not->toContain($shared);

    $this->putJson('/api/v1/app/me/devices/current/push-token', ['push_token' => null], asBearer($aliceToken))->assertNoContent();
    $this->putJson('/api/v1/app/me/devices/current/push-token', ['push_token' => 'short'], asBearer($aliceToken))->assertUnprocessable();
    $this->putJson('/api/v1/app/me/devices/current/push-token', [], asBearer($aliceToken))->assertUnprocessable();

    // not from a device token (e.g. a website session): nothing to attach it to
    app('auth')->forgetGuards();
    Sanctum::actingAs($alice);
    $this->putJson('/api/v1/app/me/devices/current/push-token', ['push_token' => $shared])->assertNotFound();
});

it('tells the user about a sign-in on a new phone, but not on the same phone again', function () {
    $user = User::factory()->create(['preferred_locale' => 'en']);
    phoneWithToken($this, $user, 'phone-one-000001', str_repeat('a', 40));
    pushFake()->sent = [];
    $before = Notification::query()->where('user_id', $user->id)->count();

    deviceToken($user, 'phone-two-000002');
    deviceToken($user, 'phone-two-000002');   // same phone again: no new notice

    expect(Notification::query()->where('user_id', $user->id)->count())->toBe($before + 1)
        ->and(Notification::query()->where('user_id', $user->id)->latest('id')->first()?->type)->toBe('account.new_device')
        ->and(pushFake()->sent)->toHaveCount(1)
        ->and(pushFake()->sent[0]->body)->toContain('Pixel 8');
});

it('refuses the log and fake push drivers in production', function () {
    foreach (['log', 'fake'] as $driver) {
        $config = new Repository(['app' => ['key' => 'x'], 'services' => ['push' => ['driver' => $driver]]]);

        expect((new ProductionConfigCheck($config, 'production'))->problems())
            ->toContain("services.push.driver uses the \"{$driver}\" driver, which is not allowed in production.");
    }
});
