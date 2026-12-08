<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Shared\Providers\ModulesServiceProvider;

return [
    AppServiceProvider::class,
    HorizonServiceProvider::class,
    ModulesServiceProvider::class,
];
