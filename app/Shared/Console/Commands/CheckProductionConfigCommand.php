<?php

declare(strict_types=1);

namespace App\Shared\Console\Commands;

use App\Shared\Security\ProductionConfigCheck;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Deploy gate (ADR-009): `php artisan hamma:check-production-config`
 * Exit code 1 when the production configuration is unsafe; the pipeline stops the release.
 */
final class CheckProductionConfigCommand extends Command
{
    protected $signature = 'hamma:check-production-config';

    protected $description = 'Fail if the production configuration is unsafe (debug, test OTP, dev-only drivers).';

    public function handle(Config $config): int
    {
        $check = new ProductionConfigCheck($config, (string) $this->laravel->environment());

        if (! $check->appliesTo()) {
            $this->info('Skipped: APP_ENV is not production.');

            return self::SUCCESS;
        }

        $problems = $check->problems();

        if ($problems === []) {
            $this->info('Production configuration check passed.');

            return self::SUCCESS;
        }

        foreach ($problems as $problem) {
            $this->error($problem);
        }

        return self::FAILURE;
    }
}
