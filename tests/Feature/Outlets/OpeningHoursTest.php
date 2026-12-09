<?php

declare(strict_types=1);

use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\BranchHour;
use App\Modules\Outlets\Models\BranchHourException;
use App\Modules\Outlets\Services\OpeningHours;
use Carbon\CarbonImmutable;

/* Decision O6, without the database. 9 Dec 2026 is a Wednesday (day 3); Tuesday is day 2. */

/**
 * @param  list<array{0: int, 1: string, 2: string}>  $weekly
 * @param  list<array<string, mixed>>  $exceptions
 */
function branchWithHours(array $weekly, array $exceptions = [], array $attributes = []): Branch
{
    $branch = new Branch($attributes + ['status' => 'active', 'is_open_24h' => false]);
    $branch->setRelation('hours', collect(array_map(
        fn (array $h): BranchHour => new BranchHour(['day_of_week' => $h[0], 'opens_at' => $h[1].':00', 'closes_at' => $h[2].':00']),
        $weekly,
    )));
    $branch->setRelation('hourExceptions', collect(array_map(function (array $e, int $i): BranchHourException {
        $exception = new BranchHourException($e);
        $exception->id = $i + 1;

        return $exception;
    }, $exceptions, array_keys($exceptions))));

    return $branch;
}

function riyadh(string $time): CarbonImmutable
{
    return CarbonImmutable::parse("2026-12-09 {$time}", 'Asia/Riyadh');
}

it('is open inside the weekly hours and says until when', function () {
    $branch = branchWithHours([[3, '08:00', '22:00']]);

    expect(app(OpeningHours::class)->status($branch, riyadh('10:00')))
        ->toMatchArray(['open_now' => true, 'closes_at' => '22:00', 'today' => [['opens_at' => '08:00', 'closes_at' => '22:00']]])
        ->and(app(OpeningHours::class)->status($branch, riyadh('22:00'))['open_now'])->toBeFalse();
});

it('uses business time even when the clock is UTC', function () {
    $branch = branchWithHours([[3, '08:00', '22:00']]);

    expect(app(OpeningHours::class)->status($branch, CarbonImmutable::parse('2026-12-09 05:30', 'UTC'))['open_now'])->toBeTrue();   // 08:30 Riyadh
});

it('keeps yesterday\'s late shift open after midnight', function () {
    $branch = branchWithHours([[2, '18:00', '02:00']]);

    expect(app(OpeningHours::class)->status($branch, riyadh('01:30')))->toMatchArray(['open_now' => true, 'closes_at' => '02:00'])
        ->and(app(OpeningHours::class)->status($branch, riyadh('02:30'))['open_now'])->toBeFalse();
});

it('handles split shifts', function () {
    $branch = branchWithHours([[3, '06:00', '12:00'], [3, '16:00', '23:00']]);
    $hours = app(OpeningHours::class);

    expect($hours->status($branch, riyadh('14:00'))['open_now'])->toBeFalse()
        ->and($hours->status($branch, riyadh('17:00'))['closes_at'])->toBe('23:00');
});

it('lets a dated exception replace the weekly hours', function () {
    $ramadan = ['starts_on' => '2026-12-01', 'ends_on' => '2026-12-30', 'is_closed' => false, 'hours' => [['opens_at' => '20:00', 'closes_at' => '03:00']]];
    $branch = branchWithHours([[3, '08:00', '22:00']], [$ramadan]);
    $hours = app(OpeningHours::class);

    expect($hours->status($branch, riyadh('10:00'))['open_now'])->toBeFalse()
        ->and($hours->status($branch, riyadh('21:00')))->toMatchArray(['open_now' => true, 'closes_at' => '03:00'])
        ->and($hours->status($branch, riyadh('21:00'))['exception'])->not->toBeNull();
});

it('closes for a closed exception day', function () {
    $branch = branchWithHours([[3, '00:00', '23:59']], [['starts_on' => '2026-12-09', 'ends_on' => '2026-12-09', 'is_closed' => true, 'hours' => null]]);

    expect(app(OpeningHours::class)->status($branch, riyadh('12:00'))['open_now'])->toBeFalse();
});

it('is never open when temporarily closed, always open when open 24 hours', function () {
    $hours = app(OpeningHours::class);

    expect($hours->status(branchWithHours([[3, '00:00', '23:59']], [], ['status' => 'temporarily_closed']), riyadh('12:00'))['open_now'])->toBeFalse()
        ->and($hours->status(branchWithHours([], [], ['is_open_24h' => true]), riyadh('03:00')))->toMatchArray(['open_now' => true, 'closes_at' => null]);
});
