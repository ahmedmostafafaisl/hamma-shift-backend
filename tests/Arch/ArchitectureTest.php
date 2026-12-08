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
    ->expect('App\Modules\System\Http\Controllers')
    ->toBeFinal()
    ->toHaveSuffix('Controller');

arch('module service providers extend the shared base provider')
    ->expect('App\Modules\System\SystemServiceProvider')
    ->toExtend('App\Shared\Providers\ModuleServiceProvider');

arch('no raw DB facade in HTTP layer')
    ->expect('App\Modules\System\Http')
    ->not->toUse('Illuminate\Support\Facades\DB');

arch('shared exceptions are client-facing ApiExceptions')
    ->expect('App\Shared\Exceptions')
    ->classes()
    ->toExtend('App\Shared\Exceptions\ApiException')
    ->ignoring('App\Shared\Exceptions\ApiException');

arch('shared middleware and services are final')
    ->expect(['App\Shared\Http\Middleware', 'App\Shared\Outbox\Outbox', 'App\Shared\Outbox\OutboxDispatcher', 'App\Shared\Http\ApiExceptionRenderer'])
    ->toBeFinal();
