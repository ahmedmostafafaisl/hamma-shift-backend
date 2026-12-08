<?php

declare(strict_types=1);

/*
 * ADR-001: modules are registered explicitly, in build order (Step 1, module dependencies).
 * Adding a module = adding its service provider here. No auto-discovery magic.
 */

return [
    'providers' => [
        App\Modules\System\SystemServiceProvider::class,
    ],
];
