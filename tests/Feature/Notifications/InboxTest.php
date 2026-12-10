<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Notifications\Services\NotificationsEraser;
use App\Shared\Contracts\Notifier;
use App\Shared\Contracts\UserDataEraser;
use App\Shared\Notifications\NotificationMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

function notifyUser(User $user, string $category = 'account', string $device = 'Pixel 8'): ?string
{
    return app(Notifier::class)->notify($user->id, new NotificationMessage(
        category: $category,
        type: 'test.'.$category,
        titleKey: 'identity::messages.notification_new_device_title',
        bodyKey: 'identity::messages.notification_new_device_body',
        parameters: ['device' => $device],
        link: ['screen' => 'outlet', 'id' => '01J00000000000000000000000'],
    ));
}

it('stores a notification in both languages and lists it in the request language', function () {
    $user = User::factory()->create();
    $id = notifyUser($user);

    $stored = Notification::query()->findOrFail($id);
    expect($stored->getTranslation('title', 'ar'))->toBe('تسجيل دخول جديد إلى حسابك')
        ->and($stored->getTranslation('body', 'en'))->toContain('Pixel 8');

    $token = deviceToken($user);   // its own new-device notice arrives too
    $this->getJson('/api/v1/app/me/notifications', asBearer($token, ['Accept-Language' => 'en']))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.1.id', $id)
        ->assertJsonPath('data.1.title', 'New sign-in to your account')
        ->assertJsonPath('data.1.link.screen', 'outlet')
        ->assertJsonPath('data.1.link.id', '01J00000000000000000000000')
        ->assertJsonPath('data.1.read', false);
});

it('pages the inbox newest first and filters unread', function () {
    $user = User::factory()->create();
    $token = deviceToken($user);
    Notification::query()->where('user_id', $user->id)->delete();
    $ids = array_map(fn ($i) => notifyUser($user), range(1, 3));

    $first = $this->getJson('/api/v1/app/me/notifications?per_page=2', asBearer($token))
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $ids[2]);
    $this->getJson('/api/v1/app/me/notifications?per_page=2&cursor='.$first->json('meta.next_cursor'), asBearer($token))
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $ids[0])->assertJsonPath('meta.next_cursor', null);

    $this->postJson("/api/v1/app/me/notifications/{$ids[1]}/read", [], asBearer($token))->assertOk()->assertJsonPath('data.read', true);
    $this->getJson('/api/v1/app/me/notifications/unread-count', asBearer($token))->assertJsonPath('data.count', 2);
    $this->getJson('/api/v1/app/me/notifications?filter[unread]=1', asBearer($token))->assertJsonCount(2, 'data');

    $this->postJson('/api/v1/app/me/notifications/read-all', [], asBearer($token))->assertNoContent();
    $this->getJson('/api/v1/app/me/notifications/unread-count', asBearer($token))->assertJsonPath('data.count', 0);

    $this->deleteJson("/api/v1/app/me/notifications/{$ids[0]}", [], asBearer($token))->assertNoContent();
    $this->getJson('/api/v1/app/me/notifications', asBearer($token))->assertJsonCount(2, 'data');
});

it('keeps notifications to their owner, super admins included', function () {
    $owner = User::factory()->create();
    $id = notifyUser($owner);

    foreach (['user', 'super_admin'] as $role) {
        [, $token] = diaryUser($role);
        $this->postJson("/api/v1/app/me/notifications/{$id}/read", [], asBearer($token))->assertNotFound();
        $this->deleteJson("/api/v1/app/me/notifications/{$id}", [], asBearer($token))->assertNotFound();
    }

    expect(Notification::query()->find($id)?->read_at)->toBeNull();

    app('auth')->forgetGuards();
    $this->getJson('/api/v1/app/me/notifications')->assertUnauthorized();
});

it('follows the preferences: safety and account always, announcements opt-out, tips opt-in', function () {
    [$user, $token] = diaryUser();

    $this->getJson('/api/v1/app/me/notification-preferences', asBearer($token))
        ->assertOk()->assertJsonPath('data', ['safety' => true, 'account' => true, 'announcements' => true, 'tips' => false]);

    expect(notifyUser($user, 'announcements'))->toBeString()
        ->and(notifyUser($user, 'tips'))->toBeNull();

    $this->putJson('/api/v1/app/me/notification-preferences', ['announcements' => false, 'tips' => true], asBearer($token))
        ->assertOk()->assertJsonPath('data.announcements', false)->assertJsonPath('data.tips', true);

    expect(notifyUser($user, 'announcements'))->toBeNull()
        ->and(notifyUser($user, 'tips'))->toBeString()
        ->and(notifyUser($user, 'safety'))->toBeString()
        ->and(notifyUser($user, 'account'))->toBeString();

    $this->putJson('/api/v1/app/me/notification-preferences', ['announcements' => false], asBearer($token))->assertUnprocessable();
});

it('prunes inbox entries after 90 days and erases a user\'s inbox', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $old = notifyUser($user);
    $this->travel(91)->days();
    $recent = notifyUser($user);
    notifyUser($other);
    NotificationPreference::query()->create(['user_id' => $user->id, 'announcements' => false, 'tips' => false]);

    Artisan::call('model:prune', ['--model' => [Notification::class]]);
    expect(Notification::query()->find($old))->toBeNull()
        ->and(Notification::query()->find($recent))->not->toBeNull();

    expect(collect(app()->tagged(UserDataEraser::TAG))->map(fn ($e) => $e::class)->all())->toContain(NotificationsEraser::class);
    app(NotificationsEraser::class)->erase($user->id);

    expect(Notification::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(Notification::query()->where('user_id', $other->id)->count())->toBe(1)
        ->and(NotificationPreference::query()->count())->toBe(0);
});
