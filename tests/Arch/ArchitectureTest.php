<?php

declare(strict_types=1);

/*
 * ADR-001 module rules, enforced on every CI run.
 * More rules are added as layers appear (Actions, Contracts, Integrations).
 */

arch('no debugging helpers left in code')
    ->expect(['dd', 'dump', 'ddd', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('security preset (no eval, shell exec, md5 for security, etc.)')
    ->preset()->security();

arch('shared kernel and modules declare strict types')
    ->expect(['App\Shared', 'App\Modules'])
    ->toUseStrictTypes();

arch('shared kernel never depends on a module')
    ->expect('App\Shared')
    ->not->toUse('App\Modules');

arch('modules never use vendor integrations directly, only contracts')
    ->expect('App\Modules')
    ->not->toUse('App\Integrations');

arch('controllers are final, invokable or thin classes with a Controller suffix')
    ->expect(['App\Modules\System\Http\Controllers', 'App\Modules\Identity\Http\Controllers', 'App\Modules\HealthProfile\Http\Controllers', 'App\Modules\Geography\Http\Controllers', 'App\Modules\Outlets\Http\Controllers', 'App\Modules\Nutrition\Http\Controllers', 'App\Modules\Diary\Http\Controllers', 'App\Modules\Notifications\Http\Controllers', 'App\Modules\Activity\Http\Controllers', 'App\Modules\Sos\Http\Controllers'])
    ->toBeFinal()
    ->toHaveSuffix('Controller');

arch('module service providers extend the shared base provider')
    ->expect(['App\Modules\System\SystemServiceProvider', 'App\Modules\Identity\IdentityServiceProvider', 'App\Modules\HealthProfile\HealthProfileServiceProvider', 'App\Modules\Geography\GeographyServiceProvider', 'App\Modules\Outlets\OutletsServiceProvider', 'App\Modules\Nutrition\NutritionServiceProvider', 'App\Modules\Diary\DiaryServiceProvider', 'App\Modules\Notifications\NotificationsServiceProvider', 'App\Modules\Activity\ActivityServiceProvider', 'App\Modules\Sos\SosServiceProvider'])
    ->toExtend('App\Shared\Providers\ModuleServiceProvider');

arch('no raw DB facade in HTTP layer')
    ->expect(['App\Modules\System\Http', 'App\Modules\Identity\Http', 'App\Modules\HealthProfile\Http', 'App\Modules\Geography\Http', 'App\Modules\Outlets\Http', 'App\Modules\Nutrition\Http', 'App\Modules\Diary\Http', 'App\Modules\Notifications\Http', 'App\Modules\Activity\Http', 'App\Modules\Sos\Http'])
    ->not->toUse('Illuminate\Support\Facades\DB');

arch('identity errors are client-facing ApiExceptions')
    ->expect('App\Modules\Identity\Exceptions')
    ->classes()
    ->toExtend('App\Shared\Exceptions\ApiException');

arch('identity controllers do not touch models directly except through relations')
    ->expect('App\Modules\Identity\Http\Controllers')
    ->not->toUse(['App\Modules\Identity\Models\OtpCode', 'App\Modules\Identity\Models\Consent']);

arch('shared exceptions are client-facing ApiExceptions')
    ->expect('App\Shared\Exceptions')
    ->classes()
    ->toExtend('App\Shared\Exceptions\ApiException')
    ->ignoring('App\Shared\Exceptions\ApiException');

arch('shared middleware and services are final')
    ->expect(['App\Shared\Http\Middleware', 'App\Shared\Outbox\Outbox', 'App\Shared\Outbox\OutboxDispatcher', 'App\Shared\Http\ApiExceptionRenderer'])
    ->toBeFinal();

arch('policies are final')
    ->expect('App\Modules\Identity\Policies')
    ->toBeFinal();

arch('health profile errors are client-facing ApiExceptions')
    ->expect('App\Modules\HealthProfile\Exceptions')
    ->classes()
    ->toExtend('App\Shared\Exceptions\ApiException');

arch('consent withdrawal listeners run synchronously (ADR-007)')
    ->expect('App\Modules\HealthProfile\Listeners')
    ->not->toImplement('Illuminate\Contracts\Queue\ShouldQueue');

arch('outlet errors are client-facing ApiExceptions')
    ->expect('App\Modules\Outlets\Exceptions')
    ->classes()
    ->toExtend('App\Shared\Exceptions\ApiException');

arch('modules other than Geography never touch geography models (ADR-001)')
    ->expect(['App\Modules\Outlets', 'App\Modules\HealthProfile', 'App\Modules\Identity'])
    ->not->toUse('App\Modules\Geography');

arch('nutrition errors are client-facing ApiExceptions')
    ->expect('App\Modules\Nutrition\Exceptions')
    ->classes()
    ->toExtend('App\Shared\Exceptions\ApiException');

arch('diary errors are client-facing ApiExceptions')
    ->expect('App\Modules\Diary\Exceptions')
    ->classes()
    ->toExtend('App\Shared\Exceptions\ApiException');

arch('the diary reads the health profile only through the shared contract')
    ->expect('App\Modules\Diary')
    ->not->toUse('App\Modules\HealthProfile');

arch('notification errors are client-facing ApiExceptions')
    ->expect('App\Modules\Notifications\Exceptions')
    ->classes()
    ->toExtend('App\Shared\Exceptions\ApiException');

arch('SOS errors are client-facing ApiExceptions')
    ->expect('App\Modules\Sos\Exceptions')
    ->classes()
    ->toExtend('App\Shared\Exceptions\ApiException');
