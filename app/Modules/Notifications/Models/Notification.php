<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Modules\Notifications\Enums\Category;
use App\Modules\Notifications\Enums\PushStatus;
use App\Shared\Contracts\OwnedByUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/**
 * One inbox entry (docs/api/notifications.md §2). Personal data, owner-only.
 *
 * @property string $id
 * @property string $user_id
 * @property Category $category
 * @property string $type
 * @property array{screen: string, id?: string, url?: string}|null $link
 * @property bool $private
 * @property string|null $broadcast_id
 * @property CarbonImmutable|null $read_at
 * @property PushStatus $push_status
 * @property CarbonImmutable|null $created_at
 */
final class Notification extends Model implements OwnedByUser
{
    use HasTranslations;
    use HasUlids;
    use MassPrunable;

    /** Decision NT7. */
    public const KEEP_DAYS = 90;

    public const UPDATED_AT = null;

    /** @var list<string> */
    public array $translatable = ['title', 'body'];

    protected $guarded = ['id'];

    public function ownerId(): string
    {
        return $this->user_id;
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }

    protected function casts(): array
    {
        return [
            'category' => Category::class,
            'link' => 'array',
            'private' => 'boolean',
            'read_at' => 'datetime',
            'push_status' => PushStatus::class,
        ];
    }
}
