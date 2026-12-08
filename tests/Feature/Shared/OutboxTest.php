<?php

declare(strict_types=1);

use App\Shared\Outbox\Outbox;
use App\Shared\Outbox\OutboxDispatcher;
use App\Shared\Outbox\OutboxMessage;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Bus\QueueingDispatcher;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\Outbox\RecordingOutboxJob;

/*
 * ADR-008 transactional outbox. Truncation (not transactions) so after-commit callbacks and
 * rollbacks behave exactly as in production.
 */

uses(DatabaseTruncation::class);

beforeEach(function () {
    config(['outbox.handlers' => ['test.happened' => RecordingOutboxJob::class]]);
    RecordingOutboxJob::$processed = 0;
    RecordingOutboxJob::$fail = false;
});

/** Makes every queue push fail, as if Redis were down. */
function queueIsDown(): void
{
    app()->forgetInstance(OutboxDispatcher::class);
    // QueueingDispatcher (not just Dispatcher), because Bus::fake() later wraps whatever is bound.
    $bus = Mockery::mock(QueueingDispatcher::class);
    $bus->shouldReceive('dispatch')->andThrow(new RuntimeException('Redis is down'));
    app()->instance(Dispatcher::class, $bus);
}

/** Queue works again (and is faked so we can assert on it). */
function queueIsBack(): void
{
    app()->forgetInstance(OutboxDispatcher::class);
    Bus::fake();
}

function recordInTransaction(): OutboxMessage
{
    return DB::transaction(fn () => app(Outbox::class)->record('test.happened', 'probe', '01JF0000000000000000000000', ['probe_id' => 1]));
}

it('refuses to record outside a transaction', function () {
    app(Outbox::class)->record('test.happened', 'probe', 1);
})->throws(LogicException::class, 'inside the transaction');

it('refuses a message type without a handler', function () {
    DB::transaction(fn () => app(Outbox::class)->record('unknown.type', 'probe', 1));
})->throws(LogicException::class, 'No outbox handler');

it('pushes the message to the critical queue right after commit (fast path)', function () {
    Bus::fake();

    $message = recordInTransaction();

    Bus::assertDispatched(RecordingOutboxJob::class, fn ($job) => $job->outboxMessageId === $message->id && $job->queue === 'critical');
    expect($message->fresh()->status)->toBe(OutboxMessage::DISPATCHED)
        ->and($message->fresh()->attempts)->toBe(1);
});

it('records and pushes nothing when the transaction rolls back', function () {
    Bus::fake();

    try {
        DB::transaction(function () {
            app(Outbox::class)->record('test.happened', 'probe', 1);
            throw new RuntimeException('business write failed');
        });
    } catch (RuntimeException) {
    }

    Bus::assertNothingDispatched();
    expect(OutboxMessage::query()->count())->toBe(0);
});

it('keeps the message when Redis is down at commit, and the relay delivers it later', function () {
    queueIsDown();
    $message = recordInTransaction();   // commit succeeds even though the push fails

    expect($message->fresh()->status)->toBe(OutboxMessage::PENDING);

    queueIsBack();
    $this->travel(6)->seconds();
    $this->artisan('outbox:relay')->assertSuccessful();

    Bus::assertDispatched(RecordingOutboxJob::class, fn ($job) => $job->outboxMessageId === $message->id);
    expect($message->fresh()->status)->toBe(OutboxMessage::DISPATCHED);
});

it('leaves fresh messages to the fast path for the first seconds', function () {
    queueIsDown();
    $message = recordInTransaction();

    queueIsBack();
    $this->artisan('outbox:relay')->assertSuccessful();

    Bus::assertNothingDispatched();
    expect($message->fresh()->status)->toBe(OutboxMessage::PENDING);
});

it('retries failed relay pushes with backoff and never gives up', function () {
    queueIsDown();
    $message = recordInTransaction();

    $this->travel(6)->seconds();
    $this->artisan('outbox:relay')->assertSuccessful();

    $fresh = $message->fresh();
    expect($fresh->status)->toBe(OutboxMessage::PENDING)
        ->and($fresh->attempts)->toBe(1)
        ->and($fresh->last_error)->toContain('Redis is down')
        ->and($fresh->available_at->isFuture())->toBeTrue();
});

it('logs a critical alert when a message waits longer than 30 seconds', function () {
    queueIsDown();
    recordInTransaction();
    Log::spy();

    $this->travel(31)->seconds();
    $this->artisan('outbox:relay')->assertSuccessful();

    Log::shouldHaveReceived('critical')->withArgs(fn (string $message, array $context) => $context['count'] === 1)->once();
});

it('processes a message once per consumer, even if delivered twice', function () {
    Bus::fake();
    $message = recordInTransaction();

    (new RecordingOutboxJob($message->id))->handle();
    (new RecordingOutboxJob($message->id))->handle();

    expect(RecordingOutboxJob::$processed)->toBe(1)
        ->and(DB::table('outbox_consumptions')->count())->toBe(1);
});

it('records nothing when the consumer fails, so the queue retry processes it', function () {
    Bus::fake();
    $message = recordInTransaction();

    RecordingOutboxJob::$fail = true;
    expect(fn () => (new RecordingOutboxJob($message->id))->handle())->toThrow(RuntimeException::class);
    expect(DB::table('outbox_consumptions')->count())->toBe(0);

    RecordingOutboxJob::$fail = false;
    (new RecordingOutboxJob($message->id))->handle();
    expect(RecordingOutboxJob::$processed)->toBe(1);
});

it('prunes delivered messages after the retention period, with their consumptions', function () {
    Bus::fake();
    $message = recordInTransaction();
    (new RecordingOutboxJob($message->id))->handle();

    $this->travel(8)->days();
    $this->artisan('model:prune', ['--model' => [OutboxMessage::class]])->assertSuccessful();

    expect(OutboxMessage::query()->count())->toBe(0)
        ->and(DB::table('outbox_consumptions')->count())->toBe(0);
});

it('schedules the relay every five seconds and the pruning hourly', function () {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('outbox:relay')
        ->expectsOutputToContain('model:prune')
        ->assertSuccessful();
});
