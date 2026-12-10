<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\BroadcastStatus;
use App\Modules\Notifications\Enums\Category;
use App\Modules\Notifications\Enums\PushStatus;
use App\Modules\Notifications\Exceptions\BroadcastNotEditableException;
use App\Modules\Notifications\Jobs\SendBroadcastChunk;
use App\Modules\Notifications\Jobs\SendNotificationPush;
use App\Modules\Notifications\Models\Broadcast;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Support\Facades\DB;

/** Staff announcements (docs/api/notifications.md §5). Every change goes to the activity log. */
final class ManageBroadcasts
{
    /** @param  array<string, mixed>  $attributes */
    public function save(User $actor, ?Broadcast $broadcast, array $attributes): Broadcast
    {
        if ($broadcast !== null && ! $broadcast->status->editable()) {
            throw new BroadcastNotEditableException;
        }

        $broadcast ??= new Broadcast(['created_by' => $actor->id, 'status' => BroadcastStatus::Draft, 'audience' => ['locale' => null]]);
        $event = $broadcast->exists ? 'broadcast.updated' : 'broadcast.created';

        if (array_key_exists('audience', $attributes)) {
            $attributes['audience'] = ['locale' => $attributes['audience']['locale'] ?? null];
        }

        $broadcast->fill($attributes);

        // Rescheduling a scheduled broadcast without a time turns it back into a draft.
        if ($broadcast->status === BroadcastStatus::Scheduled && $broadcast->scheduled_at === null) {
            $broadcast->status = BroadcastStatus::Draft;
        }

        $broadcast->save();
        $this->audit($actor, $broadcast, $event, ['fields' => array_keys($attributes)]);

        return $broadcast;
    }

    /** Sends now, or schedules when `scheduled_at` is set. */
    public function send(User $actor, Broadcast $broadcast): Broadcast
    {
        $scheduled = $broadcast->scheduled_at !== null && $broadcast->scheduled_at->isFuture();
        $target = $scheduled ? BroadcastStatus::Scheduled : BroadcastStatus::Sending;

        $claimed = Broadcast::query()->whereKey($broadcast->id)
            ->whereIn('status', [BroadcastStatus::Draft->value, BroadcastStatus::Scheduled->value])
            ->update(['status' => $target->value]);

        if ($claimed !== 1) {
            throw new BroadcastNotEditableException;
        }

        if ($target === BroadcastStatus::Sending) {
            SendBroadcastChunk::dispatch($broadcast->id)->afterCommit();
        }

        $this->audit($actor, $broadcast, $scheduled ? 'broadcast.scheduled' : 'broadcast.sent');

        return $broadcast->refresh();
    }

    public function cancel(User $actor, Broadcast $broadcast): Broadcast
    {
        $cancelled = Broadcast::query()->whereKey($broadcast->id)->where('status', BroadcastStatus::Scheduled->value)
            ->update(['status' => BroadcastStatus::Cancelled->value]);

        if ($cancelled !== 1) {
            throw new BroadcastNotEditableException;
        }

        $this->audit($actor, $broadcast, 'broadcast.cancelled');

        return $broadcast->refresh();
    }

    /** To the staff member's own inbox and phones only, to check the text. */
    public function test(User $actor, Broadcast $broadcast): void
    {
        DB::transaction(function () use ($actor, $broadcast): void {
            $notification = Notification::query()->create([
                'user_id' => $actor->id,
                'category' => Category::Account,   // always delivered, whatever the staff member's preferences
                'type' => 'broadcast.test',
                'title' => $broadcast->getTranslations('title'),
                'body' => $broadcast->getTranslations('body'),
                'link' => $broadcast->link,
                'private' => false,
                'push_status' => PushStatus::Queued,
            ]);

            SendNotificationPush::dispatch($notification->id)->afterCommit();
        });

        $this->audit($actor, $broadcast, 'broadcast.tested');
    }

    /** @param  array<string, mixed>  $properties */
    private function audit(User $actor, Broadcast $broadcast, string $event, array $properties = []): void
    {
        activity('notifications')->causedBy($actor)->performedOn($broadcast)->event($event)->withProperties($properties)->log($event);
    }
}
