<?php

declare(strict_types=1);

namespace App\Shared\Notifications;

/**
 * A notification another module asks to send (docs/api/notifications.md §6). Texts are translation
 * keys, rendered once in Arabic and English when stored. Never put health data in the parameters.
 */
final readonly class NotificationMessage
{
    public const CATEGORIES = ['safety', 'account', 'announcements', 'tips'];

    /**
     * @param  string  $category  one of self::CATEGORIES
     * @param  string  $type  e.g. account.new_device
     * @param  array<string, string>  $parameters
     * @param  array{screen: string, id?: string, url?: string}|null  $link
     */
    public function __construct(
        public string $category,
        public string $type,
        public string $titleKey,
        public string $bodyKey,
        public array $parameters = [],
        public ?array $link = null,
        public bool $private = false,
    ) {}
}
