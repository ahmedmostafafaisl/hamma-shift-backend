<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Shared\Providers\ModulesServiceProvider;

return [
    AppServiceProvider::class,
    HorizonServiceProvider::class,       // created by `php artisan horizon:install`
    ModulesServiceProvider::class,       // ADR-001 module loader; keep it last
];
