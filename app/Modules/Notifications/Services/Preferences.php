<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Enums\Category;
use App\Modules\Notifications\Models\NotificationPreference;

/** Decision NT2: safety and account always on; announcements on and tips off by default. */
final class Preferences
{
    public function allows(string $userId, Category $category): bool
    {
        if (! $category->canOptOut()) {
            return true;
        }

        $row = NotificationPreference::query()->find($userId);

        return $row === null ? $category->onByDefault() : (bool) $row->getAttribute($category->value);
    }

    /** @return array{safety: true, account: true, announcements: bool, tips: bool} */
    public function of(string $userId): array
    {
        return [
            'safety' => true,
            'account' => true,
            'announcements' => $this->allows($userId, Category::Announcements),
            'tips' => $this->allows($userId, Category::Tips),
        ];
    }
}
