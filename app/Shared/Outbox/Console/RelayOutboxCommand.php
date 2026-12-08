<?php

declare(strict_types=1);

namespace App\Shared\Outbox\Console;

use App\Shared\Outbox\OutboxDispatcher;
use App\Shared\Outbox\OutboxMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ADR-008 safety net: delivers outbox messages the after-commit fast path did not.
 * Scheduled every 5 seconds on one server (routes/console.php).
 *
 * Rows are locked with FOR UPDATE SKIP LOCKED, so two relays never push the same message.
 * A failed push is retried with backoff (2, 4, 8 … 60 s) and never given up.
 */
final class RelayOutboxCommand extends Command
{
    protected $signature = 'outbox:relay';

    protected $description = 'Deliver pending outbox messages to the queue and alert on stuck ones.';

    public function handle(OutboxDispatcher $dispatcher): int
    {
        $limit = (int) config('outbox.relay_batch_size', 100);
        $pushed = 0;
        $failed = 0;

        DB::transaction(function () use ($dispatcher, $limit, &$pushed, &$failed): void {
            $messages = OutboxMessage::query()
                ->where('status', OutboxMessage::PENDING)
                ->where('available_at', '<=', now())
                ->orderBy('id')
                ->limit($limit)
                ->lock('for update skip locked')
                ->get();

            foreach ($messages as $message) {
                try {
                    $dispatcher->push($message);
                    $pushed++;
                } catch (Throwable $e) {
                    $failed++;
                    $message->forceFill([
                        'attempts' => $message->attempts + 1,
                        'last_error' => mb_substr($e::class.': '.$e->getMessage(), 0, 500),
                        'available_at' => now()->addSeconds(min(60, 2 ** min($message->attempts + 1, 6))),
                    ])->save();
                }
            }
        });

        $this->alertOnStuckMessages();

        $this->info("Outbox relay: {$pushed} delivered, {$failed} failed.");

        return self::SUCCESS;
    }

    private function alertOnStuckMessages(): void
    {
        $threshold = now()->subSeconds((int) config('outbox.alert_after_seconds', 30));

        $stuck = OutboxMessage::query()
            ->where('status', OutboxMessage::PENDING)
            ->where('created_at', '<', $threshold);

        $count = $stuck->count();

        if ($count === 0) {
            return;
        }

        $oldest = $stuck->min('created_at');

        Log::critical('Outbox has undelivered messages past the alert threshold.', [
            'count' => $count,
            'oldest_created_at' => $oldest,
            'types' => $stuck->distinct()->pluck('type')->all(),
        ]);
    }
}
