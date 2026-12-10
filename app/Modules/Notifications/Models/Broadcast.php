<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Modules\Notifications\Enums\BroadcastStatus;
use App\Modules\Notifications\Enums\Category;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/**
 * A staff announcement (docs/api/notifications.md §5).
 *
 * @property string $id
 * @property Category $category
 * @property array{screen: string, id?: string, url?: string}|null $link
 * @property array{locale: string|null} $audience
 * @property BroadcastStatus $status
 * @property CarbonImmutable|null $scheduled_at
 * @property string $created_by
 * @property CarbonImmutable|null $sent_at
 * @property int $recipients
 * @property int $pushed
 * @property int $push_failed
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Broadcast extends Model
{
    use HasTranslations;
    use HasUlids;

    /** @var list<string> */
    public array $translatable = ['title', 'body'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'category' => Category::class,
            'link' => 'array',
            'audience' => 'array',
            'status' => BroadcastStatus::class,
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
            'recipients' => 'integer',
            'pushed' => 'integer',
            'push_failed' => 'integer',
        ];
    }
}
