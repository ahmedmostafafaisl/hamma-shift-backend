<?php

declare(strict_types=1);

namespace App\Modules\System;

use App\Shared\Providers\ModuleServiceProvider;

/**
 * Infrastructure module: API status endpoint used by clients and smoke tests
 * to confirm the module loader and the /api/v1 route groups work.
 */
final class SystemServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'System';
    }
}
