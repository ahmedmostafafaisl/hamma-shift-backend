<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\Identity\DashboardClient;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->dashboard = new DashboardClient($this);
});

function staff(string $role = 'admin'): User
{
    $user = User::factory()->withEmail('staff@example.com')->create();
    $user->assignRole($role);

    return $user;
}

function totp(User $user): string
{
    return app(Google2FA::class)->oathTotp((string) $user->fresh()?->two_factor_secret, intdiv(now()->getTimestamp(), 30));
}

/** Password step + enrolment + confirmation; returns the recovery codes. */
function enrol(DashboardClient $dashboard, User $user): array
{
    $dashboard->post('/api/v1/admin/auth/login', ['email' => 'staff@example.com', 'password' => 'Password123'])
        ->assertOk()
        ->assertExactJson(['data' => ['two_factor' => 'enrollment_required']]);

    $dashboard->post('/api/v1/admin/auth/two-factor/enroll')
        ->assertOk()
        ->assertJsonStructure(['data' => ['secret', 'otpauth_uri']]);

    return $dashboard->post('/api/v1/admin/auth/two-factor/confirm', ['code' => totp($user)])
        ->assertOk()
        ->json('data.recovery_codes');
}

it('enrols a staff member in two-factor at first login and signs them in', function () {
    $user = staff();

    $codes = enrol($this->dashboard, $user);

    expect($codes)->toHaveCount(10)
        ->and($user->fresh()?->two_factor_confirmed_at)->not->toBeNull()
        ->and($user->fresh()?->two_factor_recovery_codes)->not->toContain($codes[0]);

    $this->dashboard->get('/api/v1/admin/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.roles', ['admin'])
        ->assertJsonPath('data.two_factor_enabled', true)
        ->assertJsonMissingPath('data.two_factor_secret');
});

it('asks enrolled staff for a code at every login', function () {
    $user = staff();
    enrol($this->dashboard, $user);
    $this->dashboard->post('/api/v1/admin/auth/logout')->assertNoContent();
    $this->travel(31)->seconds();

    $this->dashboard->post('/api/v1/admin/auth/login', ['email' => 'staff@example.com', 'password' => 'Password123'])
        ->assertExactJson(['data' => ['two_factor' => 'challenge_required']]);

    $this->dashboard->get('/api/v1/admin/me')->assertStatus(403)->assertJsonPath('error.code', 'TWO_FACTOR_REQUIRED');

    $this->dashboard->post('/api/v1/admin/auth/two-factor/challenge', ['code' => totp($user)])
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);

    $this->dashboard->get('/api/v1/admin/me')->assertOk();
});

it('refuses a reused or wrong code', function () {
    $user = staff();
    enrol($this->dashboard, $user);
    $used = totp($user);   // same 30-second step as the confirmation code
    $this->dashboard->post('/api/v1/admin/auth/logout');

    $this->dashboard->post('/api/v1/admin/auth/login', ['email' => 'staff@example.com', 'password' => 'Password123']);

    $this->dashboard->post('/api/v1/admin/auth/two-factor/challenge', ['code' => $used])
        ->assertStatus(422)->assertJsonPath('error.code', 'TWO_FACTOR_INVALID');
    $this->dashboard->post('/api/v1/admin/auth/two-factor/challenge', ['code' => $used === '000000' ? '111111' : '000000'])
        ->assertStatus(422)->assertJsonPath('error.code', 'TWO_FACTOR_INVALID');
    $this->dashboard->get('/api/v1/admin/me')->assertStatus(403);
});

it('accepts each recovery code once', function () {
    $user = staff();
    $codes = enrol($this->dashboard, $user);

    foreach ([200, 422] as $status) {
        $this->dashboard->post('/api/v1/admin/auth/logout');
        $this->dashboard->post('/api/v1/admin/auth/login', ['email' => 'staff@example.com', 'password' => 'Password123']);
        $this->dashboard->post('/api/v1/admin/auth/two-factor/challenge', ['recovery_code' => strtoupper($codes[0])])->assertStatus($status);
    }

    expect($user->fresh()?->two_factor_recovery_codes)->toHaveCount(9);
});

it('refuses to enrol again once two-factor is enabled', function () {
    $user = staff();
    enrol($this->dashboard, $user);
    $this->dashboard->post('/api/v1/admin/auth/logout');
    $this->dashboard->post('/api/v1/admin/auth/login', ['email' => 'staff@example.com', 'password' => 'Password123']);

    $this->dashboard->post('/api/v1/admin/auth/two-factor/enroll')
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'TWO_FACTOR_ALREADY_ENABLED');
});

it('refuses users without a staff role', function () {
    User::factory()->withEmail('staff@example.com')->create()->assignRole('user');

    $this->dashboard->post('/api/v1/admin/auth/login', ['email' => 'staff@example.com', 'password' => 'Password123'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

it('rejects wrong dashboard credentials', function () {
    staff();

    $this->dashboard->post('/api/v1/admin/auth/login', ['email' => 'staff@example.com', 'password' => 'Wrong1234'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
});

it('requires a first-party session: no session, no dashboard login', function () {
    staff();

    $this->postJson('/api/v1/admin/auth/login', ['email' => 'staff@example.com', 'password' => 'Password123'])
        ->assertStatus(403);
});

it('ignores bearer tokens on admin endpoints', function () {
    $user = staff();
    $user->forceFill(['two_factor_confirmed_at' => now()])->save();

    $this->getJson('/api/v1/admin/me', asBearer(deviceToken($user)))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
});

it('does not accept a website session for the dashboard', function () {
    staff();

    $this->dashboard->post('/api/v1/app/auth/login', ['email' => 'staff@example.com', 'password' => 'Password123'])->assertOk();

    $this->dashboard->get('/api/v1/admin/me')->assertStatus(403)->assertJsonPath('error.code', 'TWO_FACTOR_REQUIRED');
});

it('needs the password step before any two-factor step', function () {
    $this->dashboard->post('/api/v1/admin/auth/two-factor/enroll')->assertUnauthorized();
    $this->dashboard->get('/api/v1/admin/me')->assertUnauthorized();
});

it('signs out of the dashboard', function () {
    $user = staff();
    enrol($this->dashboard, $user);

    $this->dashboard->post('/api/v1/admin/auth/logout')->assertNoContent();

    $this->dashboard->get('/api/v1/admin/me')->assertUnauthorized();
});
