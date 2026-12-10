<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Resources;

use App\Modules\Notifications\Models\Notification;
use App\Shared\Localization\TranslatedText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** An inbox entry for its owner, in the request language. @mixin Notification */
final class NotificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Notification $notification */
        $notification = $this->resource;

        return [
            'id' => $notification->id,
            'category' => $notification->category->value,
            'type' => $notification->type,
            'title' => TranslatedText::of($notification, 'title'),
            'body' => TranslatedText::of($notification, 'body'),
            'link' => $notification->link,
            'read' => $notification->read_at !== null,
            'read_at' => $notification->read_at?->toIso8601ZuluString(),
            'created_at' => $notification->created_at?->toIso8601ZuluString(),
        ];
    }
}
