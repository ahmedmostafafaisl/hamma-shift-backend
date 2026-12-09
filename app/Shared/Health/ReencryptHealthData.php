<?php

declare(strict_types=1);

namespace App\Shared\Health;

use App\Shared\Queue\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Re-encrypts one batch of rows with the current health key. Safe to re-run: a value already
 * under the current key is simply encrypted again. The payload holds only class and IDs.
 */
final class ReencryptHealthData implements ShouldQueue
{
    use Queueable;

    /**
     * @param  class-string<Model>  $modelClass
     * @param  list<int|string>  $ids
     */
    public function __construct(
        public readonly string $modelClass,
        public readonly array $ids,
    ) {
        $this->onQueue(Queues::LOW);
    }

    public function handle(HealthEncrypter $encrypter): void
    {
        $model = new ($this->modelClass);
        $columns = HealthDataRegistry::columns($model);

        foreach ($this->modelClass::query()->whereKey($this->ids)->get() as $row) {
            $changes = [];

            foreach ($columns as $column) {
                $raw = $row->getRawOriginal($column);

                if (is_string($raw)) {
                    $changes[$column] = $encrypter->encrypt($encrypter->decrypt($raw));
                }
            }

            if ($changes !== []) {
                $this->modelClass::query()->whereKey($row->getKey())->toBase()->update($changes);
            }
        }
    }
}
