<?php

declare(strict_types=1);

use App\Integrations\Push\FakePushSender;
use App\Modules\Identity\Models\User;
use App\Modules\Sos\Jobs\SendSosSms;
use App\Modules\Sos\Jobs\SosWatchdog;
use App\Modules\Sos\Models\SosLocation;
use App\Modules\Sos\Models\SosNotification;
use App\Modules\Sos\Models\SosRequest;
use App\Modules\Sos\Services\SosEraser;
use App\Modules\Sos\Services\SosRecipients;
use App\Shared\Contracts\PushSender;
use App\Shared\Contracts\UserDataEraser;
use App\Shared\Health\HealthAccessLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Identity\DashboardClient;
use Tests\TestCase;

uses(RefreshDatabase::class);

/** @return array{0: User, 1: DashboardClient} */
function operator(TestCase $test, string $role = 'health_operator'): array
{
    $user = User::factory()->withEmail()->create();
    $user->syncRoles(['user', $role]);

    return [$user, (new DashboardClient($test))->signIn($user)];
}

/** Raises an SOS through the API and returns it with the owner's token. Run before any dashboard sign-in. */
function raised(TestCase $test, bool $medical = false, bool $contacts = true): array
{
    $user = sosUser(contacts: $contacts, medical: $medical);
    $token = deviceToken($user, 'sos-phone-'.substr($user->id, -8));
    $test->putJson('/api/v1/app/me/devices/current/push-token', ['push_token' => str_repeat('t', 40)], asBearer($token))->assertNoContent();
    $id = $test->postJson('/api/v1/app/me/sos', sosBody(), diaryHeaders($token))->assertCreated()->json('data.id');

    return [SosRequest::query()->findOrFail($id), $token, $user];
}

it('lists the queue from MySQL, open first, and needs sos.manage', function () {
    fakeSms();
    [$older] = raised($this, contacts: false);
    [$acked] = raised($this, contacts: false);
    $acked->forceFill(['status' => 'acknowledged', 'acknowledged_at' => now()])->save();
    $this->travel(1)->minutes();
    [$newer] = raised($this, contacts: false);
    [, $client] = operator($this);
    [, $editor] = operator($this, 'content_editor');

    $client->get('/api/v1/admin/sos')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.id', $older->id)
        ->assertJsonPath('data.1.id', $newer->id)
        ->assertJsonPath('data.2.id', $acked->id)
        ->assertJsonPath('data.0.name', 'Aisha Rahman')
        ->assertJsonPath('data.0.has_medical_snapshot', false)
        ->assertJsonMissingPath('data.0.medical_snapshot');

    $editor->get('/api/v1/admin/sos')->assertForbidden();
    $editor->get("/api/v1/admin/sos/{$older->id}")->assertNotFound();
});

it('logs every staff view; the medical snapshot has its own logged endpoint', function () {
    fakeSms();
    [$withMedical, , $owner] = raised($this, medical: true);
    [$without] = raised($this);
    [$me, $client] = operator($this);

    $client->get("/api/v1/admin/sos/{$withMedical->id}")
        ->assertOk()->assertJsonPath('data.has_medical_snapshot', true)->assertJsonMissingPath('data.medical_snapshot')
        ->assertJsonCount(1, 'data.trail')->assertJsonCount(2, 'data.notifications');
    $client->get("/api/v1/admin/sos/{$withMedical->id}/medical-snapshot")
        ->assertOk()->assertJsonPath('data.allergies.codes', ['peanuts'])->assertJsonPath('data.medications.0.name', 'Metformin');
    $client->get("/api/v1/admin/sos/{$without->id}/medical-snapshot")->assertNotFound();

    $logs = HealthAccessLog::query()->where('actor_id', $me->id)->get();
    expect($logs->pluck('category')->all())->toBe(['sos', 'sos_snapshot'])
        ->and($logs->every(fn ($l) => $l->subject_user_id === $owner->id && $l->actor_type === 'staff'))->toBeTrue();
});

it('acknowledges once, pushes to the user, and closes with an outcome that tells the contacts', function () {
    $sms = fakeSms();
    $push = app(PushSender::class);
    assert($push instanceof FakePushSender);
    [$sos, $token] = raised($this);
    $push->sent = [];
    [$me, $client] = operator($this);
    [, $colleague] = operator($this);

    $client->post("/api/v1/admin/sos/{$sos->id}/acknowledge")->assertOk()->assertJsonPath('data.status', 'acknowledged')->assertJsonPath('data.acknowledged_by', $me->id);
    $colleague->post("/api/v1/admin/sos/{$sos->id}/acknowledge")->assertStatus(409)->assertJsonPath('error.code', 'SOS_ALREADY_ACKNOWLEDGED');

    expect($push->sent)->toHaveCount(1)->and($push->sent[0]->title)->toBe('Help is on the way');

    $client->post("/api/v1/admin/sos/{$sos->id}/notes", ['body' => 'Called; user at Bab As-Salam'])->assertCreated();
    $client->post("/api/v1/admin/sos/{$sos->id}/close", ['outcome' => 'cancelled'])->assertUnprocessable();
    $client->post("/api/v1/admin/sos/{$sos->id}/close", ['outcome' => 'referred', 'note' => 'Handed to Red Crescent'])
        ->assertOk()->assertJsonPath('data.status', 'referred');
    $client->post("/api/v1/admin/sos/{$sos->id}/close", ['outcome' => 'resolved'])->assertStatus(409)->assertJsonPath('error.code', 'SOS_CLOSED');

    expect($sms->sent)->toHaveCount(4)   // 2 when raised, 2 when closed
        ->and($sms->sent[3]['message'])->toContain('closed')
        ->and($push->sent)->toHaveCount(2)
        ->and(Activity::query()->where('log_name', 'sos')->pluck('event')->all())->toContain('sos.acknowledged', 'sos.note_added', 'sos.closed');

    $client->get("/api/v1/admin/sos/{$sos->id}")->assertOk()->assertJsonCount(2, 'data.notes');
    expect($sos->refresh()->status->value)->toBe('referred')->and($token)->toBeString();
});

it('opens a closed SOS to operators for 24 hours only; super admins keep audit access', function () {
    fakeSms();
    [$sos] = raised($this, medical: true);
    [, $client] = operator($this);
    [, $super] = operator($this, 'super_admin');

    $client->post("/api/v1/admin/sos/{$sos->id}/close", ['outcome' => 'resolved'])->assertOk();
    // move the closing time back rather than the clock, so the staff sessions stay valid
    SosRequest::query()->whereKey($sos->id)->update(['closed_at' => now()->subHours(23)]);
    $client->get("/api/v1/admin/sos/{$sos->id}/medical-snapshot")->assertOk();
    SosRequest::query()->whereKey($sos->id)->update(['closed_at' => now()->subHours(25)]);

    $client->get("/api/v1/admin/sos/{$sos->id}")->assertNotFound();
    $client->get("/api/v1/admin/sos/{$sos->id}/medical-snapshot")->assertNotFound();
    $client->get('/api/v1/admin/sos?filter[status]=closed')->assertOk()->assertJsonCount(0, 'data');
    $super->get("/api/v1/admin/sos/{$sos->id}/medical-snapshot")->assertOk();
    $super->get('/api/v1/admin/sos?filter[status]=closed')->assertJsonCount(1, 'data');
    $super->post("/api/v1/admin/sos/{$sos->id}/notes", ['body' => 'x'])->assertNotFound();
});

it('lets the owner follow, update the location of, cancel and list their SOS; nobody else', function () {
    $sms = fakeSms();
    [$sos, $token, $user] = raised($this);

    $this->getJson('/api/v1/app/me/sos/current', asBearer($token))->assertOk()->assertJsonPath('data.id', $sos->id);
    $this->postJson("/api/v1/app/me/sos/{$sos->id}/locations", ['lat' => 24.468, 'lng' => 39.612], asBearer($token))->assertNoContent();
    expect(SosLocation::query()->where('sos_id', $sos->id)->count())->toBe(1);   // within 10 s of the first point: ignored
    $this->travel(11)->seconds();
    $this->postJson("/api/v1/app/me/sos/{$sos->id}/locations", ['lat' => 24.468, 'lng' => 39.612], asBearer($token))->assertNoContent();
    expect(SosLocation::query()->where('sos_id', $sos->id)->count())->toBe(2);

    foreach (['user', 'super_admin'] as $role) {
        [, $other] = diaryUser($role);
        $this->getJson("/api/v1/app/me/sos/{$sos->id}", asBearer($other))->assertNotFound();
        $this->postJson("/api/v1/app/me/sos/{$sos->id}/cancel", [], asBearer($other))->assertNotFound();
        $this->getJson('/api/v1/app/me/sos/current', asBearer($other))->assertJsonPath('data', null);
    }

    $this->postJson("/api/v1/app/me/sos/{$sos->id}/cancel", [], asBearer($token))->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->postJson("/api/v1/app/me/sos/{$sos->id}/cancel", [], asBearer($token))->assertStatus(409);
    $this->postJson("/api/v1/app/me/sos/{$sos->id}/locations", ['lat' => 24.468, 'lng' => 39.612], asBearer($token))->assertStatus(409);
    $this->getJson('/api/v1/app/me/sos/current', asBearer($token))->assertJsonPath('data', null);
    $this->getJson('/api/v1/app/me/sos', asBearer($token))->assertOk()->assertJsonCount(1, 'data');

    expect($sms->sent)->toHaveCount(4)->and($user->id)->toBe($sos->user_id);   // contacts told it is closed
});

it('retries a failed SMS for that contact alone', function () {
    $sms = fakeSms();
    Queue::fake();
    [$sos] = raised($this);
    app(SosRecipients::class)->smsToContacts($sos, 'requested');
    [$first, $second] = SosNotification::query()->where('sos_id', $sos->id)->orderBy('id')->get()->all();
    $sms->failNext = ['+966500000001'];

    expect(fn () => (new SendSosSms($first->id))->handle($sms))->toThrow(RuntimeException::class);
    (new SendSosSms($second->id))->handle($sms);
    expect($first->refresh()->status)->toBe('pending')->and($first->last_error_code)->toBe('RuntimeException')
        ->and($second->refresh()->status)->toBe('sent');

    (new SendSosSms($first->id))->handle($sms);
    (new SendSosSms($first->id))->handle($sms);   // a duplicate job sends nothing more

    expect($first->refresh()->status)->toBe('sent')->and($first->attempts)->toBe(2)->and($sms->sent)->toHaveCount(2);
});

it('alerts when an SOS waits more than two minutes', function () {
    fakeSms();
    [$sos] = raised($this, contacts: false);
    Log::spy();

    (new SosWatchdog)->handle();
    Log::shouldNotHaveReceived('critical');

    $this->travel(3)->minutes();
    (new SosWatchdog)->handle();
    Log::shouldHaveReceived('critical')->withArgs(fn ($msg, $ctx) => $ctx['sos_request_ids'] === [$sos->id]);
});

it('detaches SOS records from a deleted account instead of deleting them', function () {
    fakeSms();
    [$sos, , $user] = raised($this, medical: true);

    expect(collect(app()->tagged(UserDataEraser::TAG))->map(fn ($e) => $e::class)->all())->toContain(SosEraser::class);
    app(SosEraser::class)->erase($user->id);
    app(SosEraser::class)->erase($user->id);

    $sos->refresh();
    expect($sos->user_id)->toBeNull()
        ->and($sos->name)->toBeNull()->and($sos->phone)->toBeNull()->and($sos->medical_snapshot)->toBeNull()
        ->and($sos->location->latitude)->toBe(24.47)
        ->and($sos->status->value)->toBe('open')
        ->and(SosLocation::query()->where('sos_id', $sos->id)->count())->toBe(0)
        ->and(SosNotification::query()->where('sos_id', $sos->id)->whereNotNull('recipient_id')->count())->toBe(0);
});
