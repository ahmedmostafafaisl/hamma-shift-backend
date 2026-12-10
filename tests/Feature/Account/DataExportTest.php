<?php

declare(strict_types=1);

use App\Modules\Identity\Models\DataExport;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Models\Notification;
use App\Shared\Health\HealthAccessLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake('local'));

function exportOwner(TestCase $test): array
{
    $user = sosUser(medical: true, attributes: ['email' => 'aisha@example.com', 'email_verified_at' => now()]);
    $user->forceFill(['password' => 'Secret-password-1'])->save();
    $token = deviceToken($user);
    $test->postJson('/api/v1/app/me/confirm', ['password' => 'Secret-password-1'], asBearer($token))->assertNoContent();

    return [$user, $token];
}

it('builds a JSON copy of the user\'s own data, encrypted at rest, and tells the user', function () {
    fakeSms();
    [$user, $token] = exportOwner($this);
    $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'manual', 'name' => 'Dates', 'energy_kcal' => 70, 'meal' => 'iftar'], diaryHeaders($token))->assertCreated();
    $this->postJson('/api/v1/app/me/sos', sosBody(['note' => 'Dizzy']), diaryHeaders($token))->assertCreated();

    $id = $this->postJson('/api/v1/app/me/exports', [], asBearer($token))->assertStatus(202)->assertHeader('Cache-Control', 'no-store, private')->json('data.id');

    $export = DataExport::query()->findOrFail($id);
    expect($export->status)->toBe('ready')
        ->and(Storage::disk('local')->get((string) $export->file_path))->not->toContain('peanuts')->not->toContain('Dates')
        ->and(Notification::query()->where('user_id', $user->id)->where('type', 'account.export_ready')->exists())->toBeTrue()
        ->and(HealthAccessLog::query()->where('subject_user_id', $user->id)->where('action', 'export')->pluck('category')->sort()->values()->all())
        ->toBe(['health_profile', 'sos_snapshot']);

    $url = (string) $this->getJson('/api/v1/app/me/exports', asBearer($token))->assertOk()->json('data.0.download_url');
    $file = $this->get($url, asBearer($token))->assertOk()->assertHeader('Content-Type', 'application/json; charset=UTF-8');
    $data = json_decode((string) $file->getContent(), true);

    expect(array_keys($data))->toContain('account', 'health_profile', 'diary', 'activity', 'notifications', 'sos')
        ->and($data['account']['email'])->toBe('aisha@example.com')
        ->and($data['account'])->not->toHaveKey('password')
        ->and($data['health_profile']['profile']['allergies']['codes'])->toBe(['peanuts'])
        ->and($data['health_profile']['emergency_contacts'])->toHaveCount(2)
        ->and($data['diary']['entries'][0]['name'])->toContain('Dates')
        ->and($data['sos']['requests'][0]['note'])->toBe('Dizzy')
        ->and($data['sos']['requests'][0]['medical_snapshot']['medications'][0]['name'])->toBe('Metformin');
});

it('allows one export a day and needs a recent confirmation', function () {
    [$user, $token] = exportOwner($this);
    $this->postJson('/api/v1/app/me/exports', [], asBearer($token))->assertStatus(202);
    $this->postJson('/api/v1/app/me/exports', [], asBearer($token))->assertStatus(429)->assertJsonPath('error.code', 'EXPORT_TOO_SOON');

    $this->travel(25)->hours();
    $this->postJson('/api/v1/app/me/exports', [], asBearer($token))->assertForbidden()->assertJsonPath('error.code', 'REAUTHENTICATION_REQUIRED');
    expect($user->id)->toBeString();
});

it('downloads only with the signed link and the owner\'s sign-in, until the file expires', function () {
    [, $token] = exportOwner($this);
    $this->postJson('/api/v1/app/me/exports', [], asBearer($token))->assertStatus(202);
    $url = (string) $this->getJson('/api/v1/app/me/exports', asBearer($token))->json('data.0.download_url');
    $unsigned = strtok($url, '?');

    $this->get((string) $unsigned, asBearer($token))->assertForbidden();

    foreach (['user', 'super_admin'] as $role) {
        [, $other] = diaryUser($role);
        $this->get($url, asBearer($other))->assertNotFound();
    }

    app('auth')->forgetGuards();
    $this->getJson($url)->assertUnauthorized();

    $this->travel(73)->hours();
    Artisan::call('model:prune', ['--model' => [DataExport::class]]);
    $export = DataExport::query()->sole();

    expect($export->status)->toBe('expired')->and($export->file_path)->toBeNull()
        ->and(Storage::disk('local')->allFiles('exports'))->toBe([]);
});

it('exports nothing for another user', function () {
    [$user, $token] = exportOwner($this);
    $other = User::factory()->create(['name' => 'Someone Else']);
    deviceToken($other, 'other-phone-00001');

    $this->postJson('/api/v1/app/me/exports', [], asBearer($token))->assertStatus(202);
    $url = (string) $this->getJson('/api/v1/app/me/exports', asBearer($token))->json('data.0.download_url');
    $content = (string) $this->get($url, asBearer($token))->getContent();

    expect($content)->not->toContain('Someone Else')->not->toContain($other->id)->toContain($user->id);
});
