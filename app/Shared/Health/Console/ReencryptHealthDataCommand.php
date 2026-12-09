<?php

declare(strict_types=1);

namespace App\Shared\Health\Console;

use App\Shared\Health\HealthDataRegistry;
use App\Shared\Health\ReencryptHealthData;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * ADR-007 key rotation: queues re-encryption of every health-encrypted row with the current key,
 * in batches on the `low` queue. Run after adding the new key and moving the old one to
 * HEALTH_DATA_PREVIOUS_KEYS.
 */
final class ReencryptHealthDataCommand extends Command
{
    protected $signature = 'health:reencrypt {--chunk=500}';

    protected $description = 'Re-encrypt health data with the current HEALTH_DATA_KEY (ADR-007 rotation)';

    public function handle(HealthDataRegistry $registry): int
    {
        $chunk = max(1, (int) $this->option('chunk'));

        foreach ($registry->models() as $modelClass) {
            $model = new $modelClass;
            $batches = 0;

            $modelClass::query()->select($model->getKeyName())->chunkById($chunk, function (Collection $rows) use ($modelClass, &$batches): void {
                ReencryptHealthData::dispatch($modelClass, array_values($rows->modelKeys()));
                $batches++;
            });

            $this->components->info("{$modelClass}: {$batches} batch(es) queued.");
        }

        return self::SUCCESS;
    }
}
