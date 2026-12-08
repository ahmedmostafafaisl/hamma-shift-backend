<?php

declare(strict_types=1);

use App\Shared\Queue\Queues;

it('runs the critical queue on its own Horizon supervisor', function () {
    expect(config('horizon.defaults.supervisor-critical.queue'))->toBe([Queues::CRITICAL])
        ->and(config('horizon.defaults.supervisor-main.queue'))->not->toContain(Queues::CRITICAL);
});

it('covers every queue with a supervisor', function () {
    $covered = array_merge(
        config('horizon.defaults.supervisor-critical.queue'),
        config('horizon.defaults.supervisor-main.queue'),
    );

    expect($covered)->toEqualCanonicalizing(Queues::all());
});

it('keeps at least two critical workers in production', function () {
    expect(config('horizon.environments.production.supervisor-critical.minProcesses'))->toBeGreaterThanOrEqual(2);
});

it('alerts quickly when critical jobs wait', function () {
    expect(config('horizon.waits.redis:critical'))->toBeLessThanOrEqual(5);
});
