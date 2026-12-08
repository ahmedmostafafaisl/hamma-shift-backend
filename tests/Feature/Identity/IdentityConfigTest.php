<?php

declare(strict_types=1);

use App\Integrations\Sms\LogSmsSender;
use App\Modules\Identity\Contracts\SmsSender;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\OtpSettings;
use App\Modules\Identity\Services\TestOtp;
use App\Shared\Security\ProductionConfigCheck;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('never accepts the test code in production, whatever the config says', function () {
    config(['otp.test_mode' => true, 'otp.test_code' => '246810']);

    $production = Mockery::mock(Application::class);
    $production->shouldReceive('environment')->andReturn('production');
    $staging = Mockery::mock(Application::class);
    $staging->shouldReceive('environment')->andReturn('staging');

    expect((new TestOtp($production))->accepts('246810'))->toBeFalse()
        ->and((new TestOtp($staging))->accepts('246810'))->toBeTrue()
        ->and((new TestOtp($staging))->accepts('135790'))->toBeFalse();
});

it('rejects a malformed test code', function () {
    config(['otp.test_mode' => true, 'otp.test_code' => '']);

    expect(app(TestOtp::class)->accepts(''))->toBeFalse();
});

it('replaces out-of-bounds OTP settings with safe defaults and logs it', function () {
    Log::shouldReceive('channel')->with('security')->andReturnSelf();
    Log::shouldReceive('warning')->twice();
    config(['otp.max_attempts' => 1000, 'otp.sms_ttl_seconds' => 5]);

    $settings = new OtpSettings;

    expect($settings->maxAttempts())->toBe(5)
        ->and($settings->smsTtlSeconds())->toBe(300);
});

it('binds the log SMS sender outside production', function () {
    expect(app(SmsSender::class))->toBeInstanceOf(LogSmsSender::class);
});

it('flags the log SMS driver in the production release gate', function () {
    $config = new Repository(['app' => ['key' => 'x'], 'services' => ['sms' => ['driver' => 'log']]]);

    expect((new ProductionConfigCheck($config, 'production'))->problems())
        ->toContain('services.sms.driver uses the "log" driver, which is not allowed in production.');
});

it('seeds the Phase 1 roles', function () {
    expect(Role::query()->pluck('name')->sort()->values()->all())
        ->toBe(['admin', 'content_editor', 'health_operator', 'nutrition_reviewer', 'super_admin', 'user']);
});

it('refuses a user with neither phone nor email unless disabled', function () {
    expect(fn () => User::factory()->create(['phone' => null, 'email' => null]))
        ->toThrow(QueryException::class);

    expect(User::factory()->disabled()->create(['phone' => null, 'email' => null])->exists)->toBeTrue();
});

it('prunes email sign-ups never verified after the configured days', function () {
    $stale = User::factory()->pendingEmail()->create(['created_at' => now()->subDays(8)]);
    $fresh = User::factory()->pendingEmail()->create();
    $active = User::factory()->create(['created_at' => now()->subDays(30)]);

    $this->artisan('model:prune', ['--model' => [User::class]])->assertSuccessful();

    expect(User::query()->pluck('id')->all())->toEqualCanonicalizing([$fresh->id, $active->id])
        ->and($stale->id)->not->toBeIn(User::query()->pluck('id')->all());
});
