<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\IntegrationsServiceProvider;
use App\Shared\Providers\ModulesServiceProvider;
use App\Shared\Providers\SharedServiceProvider;

return [
    AppServiceProvider::class,
    HorizonServiceProvider::class,
    IntegrationsServiceProvider::class,  // ADR-008 vendor adapters
    SharedServiceProvider::class,        // shared kernel (M0), before any module
    ModulesServiceProvider::class,       // ADR-001 module loader; keep it last
];
