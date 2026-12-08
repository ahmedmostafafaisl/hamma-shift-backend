<?php

declare(strict_types=1);

namespace App\Shared\Logging;

use Illuminate\Log\Logger;
use Monolog\Logger as Monolog;

/**
 * Logging "tap" (config/logging.php → 'tap' => [RedactSensitiveData::class]) that adds
 * SensitiveDataProcessor to a channel.
 */
final class RedactSensitiveData
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if ($monolog instanceof Monolog) {
            $monolog->pushProcessor(new SensitiveDataProcessor);
        }
    }
}
