<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

it('serves the status endpoint through the module loader', function () {
    $this->getJson('/api/v1/app/status')
        ->assertOk()
        ->assertExactJson(['data' => ['status' => 'ok', 'api_version' => 'v1']]);
});

it('names module routes with their group prefix', function () {
    expect(Route::has('app.system.status'))->toBeTrue()
        ->and(route('app.system.status', absolute: false))->toBe('/api/v1/app/status');
});

it('does not expose the status endpoint outside the v1 app group', function () {
    $this->getJson('/api/status')->assertNotFound();
    $this->getJson('/api/v1/admin/status')->assertNotFound();
});

it('fails the production config gate when APP_ENV is production and debug is on', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.debug' => true]);

    $this->artisan('hamma:check-production-config')
        ->expectsOutputToContain('APP_DEBUG is enabled.')
        ->assertFailed();
});

it('skips the production config gate in other environments', function () {
    $this->artisan('hamma:check-production-config')
        ->expectsOutputToContain('Skipped')
        ->assertSuccessful();
});
