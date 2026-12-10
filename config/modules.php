<?php

declare(strict_types=1);
use App\Modules\Activity\ActivityServiceProvider;
use App\Modules\Diary\DiaryServiceProvider;
use App\Modules\Geography\GeographyServiceProvider;
use App\Modules\HealthProfile\HealthProfileServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Notifications\NotificationsServiceProvider;
use App\Modules\Nutrition\NutritionServiceProvider;
use App\Modules\Outlets\OutletsServiceProvider;
use App\Modules\Sos\SosServiceProvider;
use App\Modules\System\SystemServiceProvider;

/*
 * ADR-001: modules are registered explicitly, in build order (Step 1, module dependencies).
 * Adding a module = adding its service provider here. No auto-discovery magic.
 */

return [
    'providers' => [
        SystemServiceProvider::class,
        IdentityServiceProvider::class,     // M1
        HealthProfileServiceProvider::class, // M2
        GeographyServiceProvider::class,     // M3
        OutletsServiceProvider::class,       // M4
        NutritionServiceProvider::class,     // M5
        DiaryServiceProvider::class,         // M7
        NotificationsServiceProvider::class, // Step 3.9
        ActivityServiceProvider::class,      // Step 3.10
        SosServiceProvider::class,           // M11
    ],
];
