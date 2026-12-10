<?php

declare(strict_types=1);

use App\Modules\Activity\Events\ActivitySynced;
use App\Modules\Activity\Models\ActivityDay;
use App\Modules\Activity\Models\ActivitySetting;
use App\Modules\Activity\Services\ActivityEraser;
use App\Shared\Contracts\UserDataEraser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC')));

it('syncs day totals, replaces them on the next sync and replays by key', function () {
    Event::fake([ActivitySynced::class]);
    [$user, $token] = diaryUser();
    $body = ['source' => 'apple_health', 'days' => [
        ['date' => '2026-12-09', 'steps' => 8000, 'distance_m' => 5600, 'active_kcal' => 250, 'active_minutes' => 50],
        ['date' => '2026-12-10', 'steps' => 3000],
    ]];

    $this->postJson('/api/v1/app/me/activity/sync', $body, diaryHeaders($token, 'sync-key-0001'))
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.synced', 2);
    $this->postJson('/api/v1/app/me/activity/sync', $body, diaryHeaders($token, 'sync-key-0001'))->assertOk();

    $this->postJson('/api/v1/app/me/activity/sync', ['source' => 'apple_health', 'days' => [['date' => '2026-12-10', 'steps' => 6500]]], diaryHeaders($token))
        ->assertOk();

    expect(ActivityDay::query()->where('user_id', $user->id)->count())->toBe(2)
        ->and(ActivityDay::query()->whereDate('date', '2026-12-10')->sole()->steps)->toBe(6500);
    Event::assertDispatchedTimes(ActivitySynced::class, 2);
    Event::assertDispatched(ActivitySynced::class, fn (ActivitySynced $e) => $e->userId === $user->id && $e->dates === ['2026-12-09', '2026-12-10']);
});

it('validates sync input', function () {
    [, $token] = diaryUser();
    $sync = fn (array $body) => $this->postJson('/api/v1/app/me/activity/sync', $body, diaryHeaders($token));

    $sync(['source' => 'manual', 'days' => [['date' => '2026-12-10', 'steps' => 10]]])->assertUnprocessable();
    $sync(['source' => 'apple_health', 'days' => [['date' => '2026-12-10']]])->assertUnprocessable();
    $sync(['source' => 'apple_health', 'days' => [['date' => '2026-12-10', 'steps' => 100001]]])->assertUnprocessable();
    $sync(['source' => 'apple_health', 'days' => [['date' => '2026-11-09', 'steps' => 10]]])->assertUnprocessable();
    $sync(['source' => 'apple_health', 'days' => [['date' => '2026-12-12', 'steps' => 10]]])->assertUnprocessable();
    $sync(['source' => 'apple_health', 'days' => [['date' => '2026-12-11', 'steps' => 10]]])->assertOk();   // tomorrow: time zones
    $sync(['source' => 'apple_health', 'days' => [['date' => '2026-12-10', 'steps' => 1], ['date' => '2026-12-10', 'steps' => 2]]])->assertUnprocessable();
    $sync(['source' => 'apple_health', 'days' => array_map(fn ($i) => ['date' => '2026-12-10', 'steps' => $i], range(1, 32))])->assertUnprocessable();
    $sync(['source' => 'apple_health', 'days' => [['date' => '2026-12-10', 'steps' => 1, 'heart_rate' => 80]]])->assertUnprocessable();

    app('auth')->forgetGuards();
    $this->postJson('/api/v1/app/me/activity/sync', [], ['Idempotency-Key' => 'abcdefgh1234'])->assertUnauthorized();
});

it('merges sources by taking the highest value per measure', function () {
    [, $token] = diaryUser();
    $this->postJson('/api/v1/app/me/activity/sync', ['source' => 'apple_health', 'days' => [['date' => '2026-12-10', 'steps' => 9120, 'distance_m' => 6540]]], diaryHeaders($token))->assertOk();
    $this->putJson('/api/v1/app/me/activity/days/2026-12-10/manual', ['steps' => 4000, 'active_minutes' => 72], asBearer($token))
        ->assertOk()
        ->assertJsonPath('data.steps', 9120)
        ->assertJsonPath('data.active_minutes', 72)
        ->assertJsonPath('data.sources.steps', 'apple_health')
        ->assertJsonPath('data.sources.active_minutes', 'manual')
        ->assertJsonPath('data.active_kcal', null)
        ->assertJsonPath('data.step_target', 7000)
        ->assertJsonPath('data.progress', 1.3);

    $this->deleteJson('/api/v1/app/me/activity/days/2026-12-10/manual', [], asBearer($token))->assertNoContent();
    $this->getJson('/api/v1/app/me/activity/days/2026-12-10', asBearer($token))->assertJsonPath('data.active_minutes', null)->assertJsonPath('data.steps', 9120);
    $this->putJson('/api/v1/app/me/activity/days/2026-10-01/manual', ['steps' => 10], asBearer($token))->assertUnprocessable();
});

it('lists a range with empty days and the target', function () {
    [, $token] = diaryUser();
    $this->postJson('/api/v1/app/me/activity/sync', ['source' => 'health_connect', 'days' => [['date' => '2026-12-08', 'steps' => 5000], ['date' => '2026-12-10', 'steps' => 7000]]], diaryHeaders($token))->assertOk();
    $this->putJson('/api/v1/app/me/activity/settings', ['step_target' => 10000], asBearer($token))->assertOk()->assertJsonPath('data.step_target_effective', 10000);

    $this->getJson('/api/v1/app/me/activity/days?from=2026-12-08&to=2026-12-10', asBearer($token))
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.steps', 5000)
        ->assertJsonPath('data.1.steps', 0)
        ->assertJsonPath('data.1.sources.steps', null)
        ->assertJsonPath('data.2.progress', 0.7)
        ->assertJsonPath('meta.step_target', 10000);

    $this->getJson('/api/v1/app/me/activity/days?from=2026-01-01&to=2026-12-10', asBearer($token))->assertUnprocessable();
    $this->putJson('/api/v1/app/me/activity/settings', ['step_target' => 500], asBearer($token))->assertUnprocessable();
    $this->putJson('/api/v1/app/me/activity/settings', ['step_target' => null], asBearer($token))->assertOk()
        ->assertJsonPath('data.step_target', null)->assertJsonPath('data.step_target_effective', 7000);
});

it('keeps activity to its owner, super admins included', function () {
    [, $owner] = diaryUser();
    $this->postJson('/api/v1/app/me/activity/sync', ['source' => 'apple_health', 'days' => [['date' => '2026-12-10', 'steps' => 9000]]], diaryHeaders($owner))->assertOk();

    foreach (['user', 'super_admin'] as $role) {
        [, $other] = diaryUser($role);
        $this->getJson('/api/v1/app/me/activity/days/2026-12-10', asBearer($other))->assertOk()->assertJsonPath('data.steps', 0);
        $this->deleteJson('/api/v1/app/me/activity', [], asBearer($other))->assertNoContent();
    }

    expect(ActivityDay::query()->count())->toBe(1);
});

it('disconnects one source or removes everything', function () {
    [$user, $token] = diaryUser();
    $this->postJson('/api/v1/app/me/activity/sync', ['source' => 'apple_health', 'days' => [['date' => '2026-12-10', 'steps' => 9000]]], diaryHeaders($token))->assertOk();
    $this->putJson('/api/v1/app/me/activity/days/2026-12-10/manual', ['steps' => 100], asBearer($token))->assertOk();

    $this->deleteJson('/api/v1/app/me/activity?source=apple_health', [], asBearer($token))->assertNoContent();
    expect(ActivityDay::query()->where('user_id', $user->id)->pluck('source')->map->value->all())->toBe(['manual']);

    $this->deleteJson('/api/v1/app/me/activity?source=fitbit', [], asBearer($token))->assertUnprocessable();
    $this->deleteJson('/api/v1/app/me/activity', [], asBearer($token))->assertNoContent();
    expect(ActivityDay::query()->where('user_id', $user->id)->count())->toBe(0);
});

it('erases a user\'s activity on account deletion', function () {
    [$user, $token] = diaryUser();
    [, $otherToken] = diaryUser();
    foreach ([$token, $otherToken] as $t) {
        $this->postJson('/api/v1/app/me/activity/sync', ['source' => 'apple_health', 'days' => [['date' => '2026-12-10', 'steps' => 9000]]], diaryHeaders($t))->assertOk();
    }
    $this->putJson('/api/v1/app/me/activity/settings', ['step_target' => 9000], asBearer($token))->assertOk();

    expect(collect(app()->tagged(UserDataEraser::TAG))->map(fn ($e) => $e::class)->all())->toContain(ActivityEraser::class);
    app(ActivityEraser::class)->erase($user->id);

    expect(ActivityDay::query()->count())->toBe(1)->and(ActivitySetting::query()->count())->toBe(0);
});
