<?php

declare(strict_types=1);

use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Exceptions\LastSuperAdminException;
use App\Modules\Identity\Mail\SecurityNoticeMail;
use App\Modules\Identity\Mail\StaffInvitationMail;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\StaffRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Identity\DashboardClient;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    Queue::fake();
});

function staffMember(string $role, ?string $email = null): User
{
    $user = User::factory()->withEmail($email)->create();
    $user->syncRoles(['user', $role]);

    return $user;
}

/** A dashboard signed in as a new staff member with the given role. */
function signedIn(TestCase $test, string $role): array
{
    $actor = staffMember($role);

    return [$actor, (new DashboardClient($test))->signIn($actor)];
}

describe('GET /admin/staff', function () {
    it('lists staff only, with filters and pagination', function () {
        [, $dashboard] = signedIn($this, 'admin');
        staffMember('content_editor', 'editor@example.com');
        User::factory()->withEmail('pilgrim@example.com')->create()->assignRole('user');

        $dashboard->get('/api/v1/admin/staff')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data' => [['id', 'name', 'email', 'status', 'roles', 'two_factor_enabled']], 'meta' => ['total'], 'links'])
            ->assertJsonMissingPath('data.0.permissions');

        $dashboard->get('/api/v1/admin/staff?role=content_editor')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'editor@example.com')
            ->assertJsonPath('data.0.roles', ['content_editor']);

        $dashboard->get('/api/v1/admin/staff?search=EDITOR')->assertJsonCount(1, 'data');
        $dashboard->get('/api/v1/admin/staff?per_page=1')->assertJsonCount(1, 'data')->assertJsonPath('meta.last_page', 2);
    });

    it('requires staff.manage', function () {
        [, $dashboard] = signedIn($this, 'content_editor');

        $dashboard->get('/api/v1/admin/staff')->assertStatus(403)->assertJsonPath('error.code', 'FORBIDDEN');
    });

    it('requires a dashboard session', function () {
        $this->getJson('/api/v1/admin/staff')->assertUnauthorized();
    });
});

describe('POST /admin/staff', function () {
    it('creates a staff account and emails an invitation', function () {
        [$admin, $dashboard] = signedIn($this, 'admin');

        $dashboard->post('/api/v1/admin/staff', ['name' => 'Huda', 'email' => 'Huda@Example.com', 'roles' => ['content_editor']])
            ->assertCreated()
            ->assertJsonPath('data.email', 'huda@example.com')
            ->assertJsonPath('data.roles', ['content_editor'])
            ->assertJsonPath('data.two_factor_enabled', false);

        $staff = User::query()->where('email', 'huda@example.com')->sole();
        expect($staff->status)->toBe(UserStatus::Active)
            ->and($staff->password)->toBeNull()
            ->and($staff->hasRole('user'))->toBeTrue();

        Mail::assertQueued(StaffInvitationMail::class, fn ($mail) => $mail->hasTo('huda@example.com'));
        expect(Activity::query()->where('event', 'staff.created')->where('causer_id', $admin->id)->where('subject_id', $staff->id)->exists())->toBeTrue();
    });

    it('lets an invited staff member set a password and reach two-factor enrolment', function () {
        [, $dashboard] = signedIn($this, 'admin');
        $dashboard->post('/api/v1/admin/staff', ['name' => 'Huda', 'email' => 'huda@example.com', 'roles' => ['content_editor']]);

        $this->postJson('/api/v1/app/auth/password/forgot', ['email' => 'huda@example.com'])->assertStatus(202);
        $this->postJson('/api/v1/app/auth/password/reset', [
            'email' => 'huda@example.com', 'code' => lastOtpCode(), 'password' => 'Secret123', 'password_confirmation' => 'Secret123',
        ])->assertNoContent();

        expect(User::query()->where('email', 'huda@example.com')->sole()->hasVerifiedEmail())->toBeTrue();

        (new DashboardClient($this))->post('/api/v1/admin/auth/login', ['email' => 'huda@example.com', 'password' => 'Secret123'])
            ->assertOk()
            ->assertJsonPath('data.two_factor', 'enrollment_required');
    });

    it('adds staff roles to an existing app account and keeps its password', function () {
        [, $dashboard] = signedIn($this, 'admin');
        $user = User::factory()->withEmail('sara@example.com')->create();
        $user->assignRole('user');

        $dashboard->post('/api/v1/admin/staff', ['name' => 'Ignored', 'email' => 'sara@example.com', 'roles' => ['health_operator']])
            ->assertCreated()
            ->assertJsonPath('data.id', $user->id);

        expect($user->fresh()?->password)->not->toBeNull()
            ->and($user->fresh()?->hasRole('health_operator'))->toBeTrue();
    });

    it('clears the password of a never-verified sign-up it takes over', function () {
        [, $dashboard] = signedIn($this, 'admin');
        User::factory()->pendingEmail('pending@example.com')->create();

        $dashboard->post('/api/v1/admin/staff', ['name' => 'P', 'email' => 'pending@example.com', 'roles' => ['content_editor']])->assertCreated();

        $user = User::query()->where('email', 'pending@example.com')->sole();
        expect($user->password)->toBeNull()->and($user->status)->toBe(UserStatus::Active);
    });

    it('refuses an existing staff member', function () {
        [, $dashboard] = signedIn($this, 'admin');
        staffMember('content_editor', 'editor@example.com');

        $dashboard->post('/api/v1/admin/staff', ['name' => 'E', 'email' => 'editor@example.com', 'roles' => ['health_operator']])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'STAFF_ALREADY_EXISTS');
    });

    it('lets only a super admin grant admin', function () {
        [, $admin] = signedIn($this, 'admin');
        $admin->post('/api/v1/admin/staff', ['name' => 'A', 'email' => 'a@example.com', 'roles' => ['admin']])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'ROLE_REQUIRES_SUPER_ADMIN');

        [, $super] = signedIn($this, 'super_admin');
        $super->post('/api/v1/admin/staff', ['name' => 'A', 'email' => 'a@example.com', 'roles' => ['admin']])->assertCreated();
    });

    it('validates the request', function () {
        [, $dashboard] = signedIn($this, 'admin');

        $dashboard->post('/api/v1/admin/staff', ['name' => '', 'email' => 'bad', 'roles' => ['user']])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['name', 'email', 'roles.0']]]);
    });
});

describe('PATCH /admin/staff/{id}', function () {
    it('replaces roles and renames', function () {
        [, $dashboard] = signedIn($this, 'admin');
        $staff = staffMember('content_editor');

        $dashboard->patch("/api/v1/admin/staff/{$staff->id}", ['name' => 'New Name', 'roles' => ['nutrition_reviewer', 'health_operator']])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name');

        expect($staff->fresh()?->getRoleNames()->sort()->values()->all())->toBe(['health_operator', 'nutrition_reviewer', 'user']);
        expect(Activity::query()->where('event', 'staff.updated')->sole()->properties['roles_removed'])->toBe(['content_editor']);
    });

    it('disables a staff member and signs them out everywhere', function () {
        [, $dashboard] = signedIn($this, 'admin');
        $staff = staffMember('content_editor');
        $staff->createToken('device:android');

        $dashboard->patch("/api/v1/admin/staff/{$staff->id}", ['status' => 'disabled'])
            ->assertOk()
            ->assertJsonPath('data.status', 'disabled');

        expect($staff->tokens()->count())->toBe(0);
    });

    it('does not let anyone change their own roles or status', function () {
        [$admin, $dashboard] = signedIn($this, 'super_admin');

        $dashboard->patch("/api/v1/admin/staff/{$admin->id}", ['roles' => ['admin']])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'CANNOT_CHANGE_OWN_ACCESS');
        $dashboard->patch("/api/v1/admin/staff/{$admin->id}", ['status' => 'disabled'])->assertStatus(403);
        $dashboard->patch("/api/v1/admin/staff/{$admin->id}", ['name' => 'Me'])->assertOk();
    });

    it('does not let an admin manage another admin', function () {
        [, $dashboard] = signedIn($this, 'admin');
        $other = staffMember('admin');

        $dashboard->patch("/api/v1/admin/staff/{$other->id}", ['status' => 'disabled'])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'ROLE_REQUIRES_SUPER_ADMIN');
    });

    it('answers 404 for app users and unknown IDs', function () {
        [, $dashboard] = signedIn($this, 'admin');
        $pilgrim = User::factory()->create();
        $pilgrim->assignRole('user');

        $dashboard->patch("/api/v1/admin/staff/{$pilgrim->id}", ['name' => 'X'])->assertNotFound();
        $dashboard->patch('/api/v1/admin/staff/01JAAAAAAAAAAAAAAAAAAAAAAA', ['name' => 'X'])->assertNotFound();
    });

    it('never leaves the platform without an active super admin', function () {
        $only = staffMember('super_admin');

        expect(fn () => app(StaffRules::class)->ensureNotLastSuperAdmin($only))->toThrow(LastSuperAdminException::class);

        staffMember('super_admin');
        app(StaffRules::class)->ensureNotLastSuperAdmin($only);   // another one exists: no exception
    });
});

describe('DELETE /admin/staff/{id}/roles', function () {
    it('turns a staff member back into an app user', function () {
        [, $dashboard] = signedIn($this, 'admin');
        $staff = staffMember('content_editor');

        $dashboard->delete("/api/v1/admin/staff/{$staff->id}/roles")->assertNoContent();

        expect($staff->fresh()?->getRoleNames()->all())->toBe(['user'])
            ->and($staff->fresh()?->isStaff())->toBeFalse();
        $dashboard->get('/api/v1/admin/staff')->assertJsonCount(1, 'data');
    });
});

describe('POST /admin/staff/{id}/two-factor/reset', function () {
    it('is for holders of two_factor.reset only', function () {
        [, $dashboard] = signedIn($this, 'admin');
        $staff = staffMember('content_editor');

        $dashboard->post("/api/v1/admin/staff/{$staff->id}/two-factor/reset")->assertStatus(403);
    });

    it('clears two-factor, notifies the person and is audited', function () {
        [, $dashboard] = signedIn($this, 'super_admin');
        $staff = staffMember('content_editor', 'editor@example.com');
        $staff->forceFill(['two_factor_secret' => 'SECRET', 'two_factor_confirmed_at' => now()])->save();

        $dashboard->post("/api/v1/admin/staff/{$staff->id}/two-factor/reset")->assertNoContent();

        $staff->refresh();
        expect($staff->two_factor_confirmed_at)->toBeNull()->and($staff->two_factor_secret)->toBeNull();
        Mail::assertQueued(SecurityNoticeMail::class, fn ($mail) => $mail->hasTo('editor@example.com'));
        expect(Activity::query()->where('event', 'staff.two_factor_reset')->exists())->toBeTrue();
    });
});

describe('roles', function () {
    it('lists roles with permissions for super admins only', function () {
        [, $admin] = signedIn($this, 'admin');
        $admin->get('/api/v1/admin/roles')->assertStatus(403);

        [, $super] = signedIn($this, 'super_admin');
        $roles = collect($super->get('/api/v1/admin/roles')->assertOk()->assertJsonCount(6, 'data')->json('data'))->keyBy('name');

        // Other modules add their own permissions to admin; Identity's must be there.
        expect($roles['admin']['editable'])->toBeTrue()
            ->and($roles['admin']['permissions'])->toContain('staff.manage', 'users.manage', 'users.view')
            ->and($roles['super_admin']['editable'])->toBeFalse();
    });

    it('replaces a role\'s permissions', function () {
        [, $dashboard] = signedIn($this, 'super_admin');

        $dashboard->put('/api/v1/admin/roles/content_editor/permissions', ['permissions' => ['users.view']])
            ->assertOk()
            ->assertJsonPath('data.permissions', ['users.view']);

        expect(staffMember('content_editor')->checkPermissionTo('users.view'))->toBeTrue();
        expect(Activity::query()->where('event', 'role.permissions_updated')->exists())->toBeTrue();
    });

    it('refuses to edit super_admin or to grant unknown permissions', function () {
        [, $dashboard] = signedIn($this, 'super_admin');

        $dashboard->put('/api/v1/admin/roles/super_admin/permissions', ['permissions' => []])->assertNotFound();
        $dashboard->put('/api/v1/admin/roles/admin/permissions', ['permissions' => ['nuke.everything']])->assertStatus(422);
    });
});
