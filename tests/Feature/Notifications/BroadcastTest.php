<?php

declare(strict_types=1);

use App\Integrations\Push\FakePushSender;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Contracts\PushSender;
use App\Modules\Notifications\Jobs\ReleaseDueBroadcasts;
use App\Modules\Notifications\Jobs\SendBroadcastChunk;
use App\Modules\Notifications\Models\Broadcast;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Notifications\Services\BroadcastAudience;
use App\Modules\Notifications\Services\PushDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Identity\DashboardClient;
use Tests\TestCase;

uses(RefreshDatabase::class);

/** @return array{0: User, 1: DashboardClient} */
function broadcaster(TestCase $test, string $role = 'content_editor'): array
{
    $user = User::factory()->withEmail()->create();
    $user->syncRoles(['user', $role]);

    return [$user, (new DashboardClient($test))->signIn($user)];
}

function broadcastBody(array $overrides = []): array
{
    return $overrides + [
        'category' => 'announcements',
        'title' => ['ar' => 'ساعات رمضان', 'en' => 'Ramadan hours'],
        'body' => ['ar' => 'تعرف على ساعات عمل المطاعم الصحية.', 'en' => 'See the opening hours of healthy outlets.'],
        'link' => ['screen' => 'outlet', 'id' => '01J00000000000000000000000'],
    ];
}

it('needs notifications.send, and notifications.safety for safety broadcasts', function () {
    [, $nutrition] = broadcaster($this, 'nutrition_reviewer');
    [, $editor] = broadcaster($this);
    [, $admin] = broadcaster($this, 'admin');

    $nutrition->get('/api/v1/admin/broadcasts')->assertForbidden();
    $nutrition->post('/api/v1/admin/broadcasts', broadcastBody())->assertForbidden();
    $editor->post('/api/v1/admin/broadcasts', broadcastBody(['category' => 'safety']))->assertForbidden();
    $id = $admin->post('/api/v1/admin/broadcasts', broadcastBody(['category' => 'safety']))->assertCreated()->json('data.id');
    $editor->post("/api/v1/admin/broadcasts/{$id}/send")->assertForbidden();
    $editor->patch("/api/v1/admin/broadcasts/{$id}", ['title' => ['ar' => 'أ', 'en' => 'A']])->assertForbidden();
    $this->getJson('/api/v1/admin/broadcasts')->assertUnauthorized();
});

it('validates both languages, lengths and links', function () {
    [, $editor] = broadcaster($this);

    $editor->post('/api/v1/admin/broadcasts', broadcastBody(['title' => ['en' => 'Only English']]))->assertUnprocessable();
    $editor->post('/api/v1/admin/broadcasts', broadcastBody(['body' => ['ar' => str_repeat('ب', 301), 'en' => 'x']]))->assertUnprocessable();
    $editor->post('/api/v1/admin/broadcasts', broadcastBody(['link' => ['screen' => 'url', 'url' => 'http://example.com']]))->assertUnprocessable();
    $editor->post('/api/v1/admin/broadcasts', broadcastBody(['link' => ['screen' => 'url', 'url' => 'https://example.com/ramadan']]))->assertCreated();
    $editor->post('/api/v1/admin/broadcasts', broadcastBody(['category' => 'promo']))->assertUnprocessable();
    $editor->post('/api/v1/admin/broadcasts', broadcastBody(['link' => null]))->assertCreated();
    $noLink = broadcastBody();
    unset($noLink['link']);
    $id = $editor->post('/api/v1/admin/broadcasts', $noLink)->assertCreated()->json('data.id');
    $editor->patch("/api/v1/admin/broadcasts/{$id}", ['title' => ['ar' => 'عنوان', 'en' => 'Title']])->assertOk()->assertJsonPath('data.title.en', 'Title');
    $editor->post('/api/v1/admin/broadcasts', broadcastBody(['scheduled_at' => now()->addMinute()->toIso8601String()]))->assertUnprocessable();
});

it('sends to everyone who has not opted out, in chunks, and counts', function () {
    $sender = app(PushSender::class);
    assert($sender instanceof FakePushSender);
    $users = User::factory()->count(3)->create();
    NotificationPreference::query()->create(['user_id' => $users[0]->id, 'announcements' => false, 'tips' => false]);
    $withPhone = $users[1];
    $token = deviceToken($withPhone, 'phone-broadcast-01');
    $this->putJson('/api/v1/app/me/devices/current/push-token', ['push_token' => str_repeat('p', 40)], asBearer($token))->assertNoContent();
    $sender->sent = [];
    // signed in last: the dashboard session would otherwise answer for the bearer request above
    [, $editor] = broadcaster($this);

    $id = $editor->post('/api/v1/admin/broadcasts', broadcastBody())->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
    $editor->post("/api/v1/admin/broadcasts/{$id}/send")->assertOk();

    $broadcast = Broadcast::query()->findOrFail($id);
    $everyone = User::query()->where('status', 'active')->count();   // includes the editor

    expect($broadcast->status->value)->toBe('sent')
        ->and($broadcast->recipients)->toBe($everyone - 1)
        ->and($broadcast->pushed)->toBe(1)
        ->and(Notification::query()->where('broadcast_id', $id)->where('user_id', $users[0]->id)->exists())->toBeFalse()
        ->and($sender->sent)->toHaveCount(1);

    $editor->post("/api/v1/admin/broadcasts/{$id}/send")->assertStatus(409)->assertJsonPath('error.code', 'BROADCAST_NOT_EDITABLE');
    $editor->patch("/api/v1/admin/broadcasts/{$id}", ['title' => ['ar' => 'أ', 'en' => 'A']])->assertStatus(409);
    $editor->get("/api/v1/admin/broadcasts/{$id}")->assertOk()->assertJsonPath('data.recipients', $everyone - 1);

    expect(Activity::query()->where('log_name', 'notifications')->pluck('event')->all())->toContain('broadcast.created', 'broadcast.sent');
});

it('runs large audiences in chunks on the low queue without duplicates', function () {
    Queue::fake();
    [, $editor] = broadcaster($this);
    $id = $editor->post('/api/v1/admin/broadcasts', broadcastBody())->json('data.id');
    $editor->post("/api/v1/admin/broadcasts/{$id}/send")->assertOk();
    Queue::assertPushedOn('low', SendBroadcastChunk::class);

    User::factory()->count(5)->create();
    $chunk = new SendBroadcastChunk($id);
    $chunk->handle(app(BroadcastAudience::class), app(PushDelivery::class));
    $count = Notification::query()->where('broadcast_id', $id)->count();
    Broadcast::query()->whereKey($id)->update(['status' => 'sending']);
    $chunk->handle(app(BroadcastAudience::class), app(PushDelivery::class));

    expect(Notification::query()->where('broadcast_id', $id)->count())->toBe($count);
});

it('targets one language and reaches only users who opted in to tips', function () {
    [, $admin] = broadcaster($this, 'admin');
    $arabic = User::factory()->create(['preferred_locale' => 'ar']);
    $english = User::factory()->create(['preferred_locale' => 'en']);
    NotificationPreference::query()->create(['user_id' => $english->id, 'announcements' => true, 'tips' => true]);

    $byLanguage = $admin->post('/api/v1/admin/broadcasts', broadcastBody(['audience' => ['locale' => 'ar']]))->json('data.id');
    $admin->post("/api/v1/admin/broadcasts/{$byLanguage}/send")->assertOk();
    expect(Notification::query()->where('broadcast_id', $byLanguage)->pluck('user_id')->all())->toContain($arabic->id)->not->toContain($english->id);

    $tips = $admin->post('/api/v1/admin/broadcasts', broadcastBody(['category' => 'tips']))->json('data.id');
    $admin->post("/api/v1/admin/broadcasts/{$tips}/send")->assertOk();
    expect(Notification::query()->where('broadcast_id', $tips)->pluck('user_id')->all())->toBe([$english->id]);

    // safety ignores opt-outs
    NotificationPreference::query()->whereKey($english->id)->update(['announcements' => false]);
    $safety = $admin->post('/api/v1/admin/broadcasts', broadcastBody(['category' => 'safety']))->json('data.id');
    $admin->post("/api/v1/admin/broadcasts/{$safety}/send")->assertOk();
    expect(Notification::query()->where('broadcast_id', $safety)->pluck('user_id')->all())->toContain($english->id, $arabic->id);
});

it('schedules, releases when due, and cancels', function () {
    [, $editor] = broadcaster($this);
    User::factory()->create();
    $at = now()->addHour()->startOfMinute();

    $id = $editor->post('/api/v1/admin/broadcasts', broadcastBody(['scheduled_at' => $at->toIso8601String()]))->json('data.id');
    $editor->post("/api/v1/admin/broadcasts/{$id}/send")->assertOk()->assertJsonPath('data.status', 'scheduled');

    (new ReleaseDueBroadcasts)->handle();
    expect(Notification::query()->where('broadcast_id', $id)->count())->toBe(0);

    $this->travelTo($at->addMinute());
    (new ReleaseDueBroadcasts)->handle();
    expect(Broadcast::query()->findOrFail($id)->status->value)->toBe('sent')
        ->and(Notification::query()->where('broadcast_id', $id)->count())->toBeGreaterThan(0);

    $this->travelBack();
    $later = $editor->post('/api/v1/admin/broadcasts', broadcastBody(['scheduled_at' => now()->addDay()->toIso8601String()]))->json('data.id');
    $editor->post("/api/v1/admin/broadcasts/{$later}/send")->assertOk();
    $editor->post("/api/v1/admin/broadcasts/{$later}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    $editor->post("/api/v1/admin/broadcasts/{$later}/cancel")->assertStatus(409);
});

it('test-sends to the staff member only', function () {
    [$me, $editor] = broadcaster($this);
    User::factory()->create();
    $id = $editor->post('/api/v1/admin/broadcasts', broadcastBody())->json('data.id');

    $editor->post("/api/v1/admin/broadcasts/{$id}/test")->assertNoContent();

    expect(Notification::query()->where('type', 'broadcast.test')->pluck('user_id')->all())->toBe([$me->id])
        ->and(Broadcast::query()->findOrFail($id)->status->value)->toBe('draft');
});
