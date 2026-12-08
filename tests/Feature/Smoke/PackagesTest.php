<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Laravel\Pulse\Pulse;
use Laravel\Sanctum\Sanctum;
use Laravel\Scout\Searchable;
use MatanYadaev\EloquentSpatial\Objects\Point;
use PragmaRX\Google2FA\Google2FA;
use Spatie\MediaLibrary\HasMedia;
use Spatie\Permission\Models\Role;
use Spatie\QueryBuilder\QueryBuilder;
use Spatie\Translatable\HasTranslations;

/*
 * ADR-011 follow-up: dependency resolution passed in Step 3.0a; these tests prove each
 * package actually boots and works on Laravel 13 at runtime. Feature use is tested in its module.
 */

uses(RefreshDatabase::class);

it('boots the framework and reports Laravel 13 on PHP 8.4', function () {
    expect(Artisan::call('about', ['--only' => 'environment']))->toBe(0)
        ->and(app()->version())->toStartWith('13.')
        ->and(PHP_VERSION)->toStartWith('8.4');
});

it('has the expected tables from published package migrations', function (string $table) {
    expect(Schema::hasTable($table))->toBeTrue();
})->with([
    'personal_access_tokens',   // laravel/sanctum
    'roles',                    // spatie/laravel-permission
    'permissions',
    'media',                    // spatie/laravel-medialibrary
    'activity_log',             // spatie/laravel-activitylog
    'pulse_entries',            // laravel/pulse
]);

it('loads laravel/sanctum', function () {
    expect(class_exists(Sanctum::class))->toBeTrue()
        ->and(config('sanctum'))->toBeArray();
});

it('loads laravel/horizon and registers its command', function () {
    expect(Artisan::all())->toHaveKey('horizon');
});

it('loads laravel/scout with the database engine', function () {
    expect(trait_exists(Searchable::class))->toBeTrue()
        ->and(config('scout.driver'))->toBe('database');
});

it('loads laravel/pulse', function () {
    expect(class_exists(Pulse::class))->toBeTrue();
});

it('creates a role with spatie/laravel-permission', function () {
    $role = Role::create(['name' => 'smoke-test-role', 'guard_name' => 'web']);

    expect($role->exists)->toBeTrue();
});

it('loads spatie/laravel-translatable, query-builder, medialibrary and activitylog', function () {
    expect(trait_exists(HasTranslations::class))->toBeTrue()
        ->and(class_exists(QueryBuilder::class))->toBeTrue()
        ->and(interface_exists(HasMedia::class))->toBeTrue()
        ->and(function_exists('activity'))->toBeTrue();
});

it('loads matanyadaev/laravel-eloquent-spatial', function () {
    expect(class_exists(Point::class))->toBeTrue();
});

it('validates Saudi phone numbers with propaganistas/laravel-phone', function (string $phone, bool $valid) {
    expect(Validator::make(['phone' => $phone], ['phone' => 'phone:SA'])->passes())->toBe($valid);
})->with([
    ['+966501234567', true],
    ['0501234567', true],
    ['+96650', false],
    ['not-a-phone', false],
]);

it('generates TOTP secrets with pragmarx/google2fa', function () {
    $secret = (new Google2FA)->generateSecretKey();

    expect(strlen($secret))->toBeGreaterThanOrEqual(16);
});

it('registers the dedoc/scramble documentation routes', function () {
    $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => $route->uri());

    expect($uris)->toContain('docs/api')
        ->and($uris)->toContain('docs/api.json');
});

it('includes the System status route in the generated OpenAPI document', function () {
    expect(Artisan::call('scramble:export', ['--path' => storage_path('framework/testing/openapi.json')]))->toBe(0);

    $spec = json_decode(file_get_contents(storage_path('framework/testing/openapi.json')), true);

    expect($spec['paths'] ?? [])->toHaveKey('/v1/app/status');
})->skip(fn () => ! array_key_exists('scramble:export', Artisan::all()), 'scramble:export not available in this Scramble version');
