<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\Category;
use App\Modules\Notifications\Models\Broadcast;
use Illuminate\Database\Eloquent\Builder;

/**
 * Decision NT5: active users, optionally of one language, minus those who turned the category
 * off (safety ignores opt-outs; tips reach only users who opted in).
 */
final class BroadcastAudience
{
    /** @return Builder<User> */
    public function query(Broadcast $broadcast): Builder
    {
        $query = User::query()->where('status', UserStatus::Active->value);
        $locale = $broadcast->audience['locale'] ?? null;

        if (is_string($locale)) {
            $query->where('preferred_locale', $locale);
        }

        return match ($broadcast->category) {
            Category::Announcements => $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('notification_preferences')
                ->whereColumn('notification_preferences.user_id', 'users.id')->where('announcements', false)),
            Category::Tips => $query->whereExists(fn ($q) => $q->selectRaw('1')->from('notification_preferences')
                ->whereColumn('notification_preferences.user_id', 'users.id')->where('tips', true)),
            default => $query,
        };
    }
}
