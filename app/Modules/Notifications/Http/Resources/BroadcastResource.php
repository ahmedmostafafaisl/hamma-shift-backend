<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Resources;

use App\Modules\Notifications\Models\Broadcast;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Broadcast */
final class BroadcastResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Broadcast $broadcast */
        $broadcast = $this->resource;

        return [
            'id' => $broadcast->id,
            'category' => $broadcast->category->value,
            'title' => $broadcast->getTranslations('title'),
            'body' => $broadcast->getTranslations('body'),
            'link' => $broadcast->link,
            'audience' => $broadcast->audience,
            'status' => $broadcast->status->value,
            'scheduled_at' => $broadcast->scheduled_at?->toIso8601ZuluString(),
            'sent_at' => $broadcast->sent_at?->toIso8601ZuluString(),
            'created_by' => $broadcast->created_by,
            'recipients' => $broadcast->recipients,
            'pushed' => $broadcast->pushed,
            'push_failed' => $broadcast->push_failed,
            'created_at' => $broadcast->created_at?->toIso8601ZuluString(),
            'updated_at' => $broadcast->updated_at?->toIso8601ZuluString(),
        ];
    }
}
