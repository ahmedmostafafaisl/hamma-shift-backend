<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Shared\Providers\ModulesServiceProvider;

// `php artisan horizon:install` adds App\Providers\HorizonServiceProvider here.
// Only list providers whose classes exist, or every artisan command fails at boot.
return [
    AppServiceProvider::class,
    ModulesServiceProvider::class,       // ADR-001 module loader
];
