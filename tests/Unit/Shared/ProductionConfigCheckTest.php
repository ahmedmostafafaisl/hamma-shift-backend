<?php

declare(strict_types=1);

use App\Shared\Security\ProductionConfigCheck;
use Illuminate\Config\Repository;

function safeProductionConfig(array $overrides = []): Repository
{
    return new Repository(array_replace_recursive([
        'app' => ['debug' => false, 'key' => 'base64:abc'],
        'otp' => ['test_mode' => false, 'test_code' => null],
        'mail' => ['default' => 'smtp'],
        'queue' => ['default' => 'redis'],
        'cache' => ['default' => 'redis'],
        'session' => ['driver' => 'redis'],
        'health' => ['key' => 'base64:health-key'],
    ], $overrides));
}

it('passes a safe production configuration', function () {
    expect((new ProductionConfigCheck(safeProductionConfig(), 'production'))->problems())->toBe([]);
});

it('flags the universal test OTP in production without revealing the code', function () {
    $config = safeProductionConfig(['otp' => ['test_mode' => true, 'test_code' => '493817']]);

    $problems = (new ProductionConfigCheck($config, 'production'))->problems();

    expect($problems)->toHaveCount(1)
        ->and($problems[0])->toContain('OTP test mode')
        ->and(implode(' ', $problems))->not->toContain('493817');
});

it('flags debug mode and a missing app key', function () {
    $config = safeProductionConfig(['app' => ['debug' => true, 'key' => '']]);

    expect((new ProductionConfigCheck($config, 'production'))->problems())->toHaveCount(2);
});

it('flags development-only drivers', function (string $key, string $driver) {
    [$section, $name] = explode('.', $key);
    $config = safeProductionConfig([$section => [$name => $driver]]);

    expect((new ProductionConfigCheck($config, 'production'))->problems())->toHaveCount(1);
})->with([
    ['mail.default', 'log'],
    ['mail.default', 'array'],
    ['queue.default', 'sync'],
    ['cache.default', 'array'],
    ['session.driver', 'array'],
]);

it('does not apply outside production', function (string $environment) {
    $config = safeProductionConfig(['app' => ['debug' => true], 'otp' => ['test_mode' => true]]);
    $check = new ProductionConfigCheck($config, $environment);

    expect($check->appliesTo())->toBeFalse()
        ->and($check->problems())->toBe([]);
})->with(['local', 'testing', 'staging']);

it('requires a health data key different from APP_KEY', function () {
    expect((new ProductionConfigCheck(safeProductionConfig(['health' => ['key' => '']]), 'production'))->problems())
        ->toBe(['HEALTH_DATA_KEY is not set.']);

    expect((new ProductionConfigCheck(safeProductionConfig(['health' => ['key' => 'base64:abc']]), 'production'))->problems())
        ->toBe(['HEALTH_DATA_KEY must differ from APP_KEY.']);
});
