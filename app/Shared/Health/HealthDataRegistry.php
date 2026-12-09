<?php

declare(strict_types=1);

namespace App\Shared\Health;

use Illuminate\Database\Eloquent\Model;

/**
 * Models with HealthEncrypted columns, registered by their modules, so `health:reencrypt`
 * can rotate the key without the shared kernel knowing any module.
 */
final class HealthDataRegistry
{
    /** @var list<class-string<Model>> */
    private array $models = [];

    /** @param  class-string<Model>  $model */
    public function register(string $model): void
    {
        if (! in_array($model, $this->models, true)) {
            $this->models[] = $model;
        }
    }

    /** @return list<class-string<Model>> */
    public function models(): array
    {
        return $this->models;
    }

    /** @return list<string> health-encrypted columns of the model */
    public static function columns(Model $model): array
    {
        $columns = [];

        foreach ($model->getCasts() as $column => $cast) {
            if (str_starts_with($cast, HealthEncrypted::class)) {
                $columns[] = $column;
            }
        }

        return $columns;
    }
}
