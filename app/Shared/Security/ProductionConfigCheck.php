<?php

declare(strict_types=1);

namespace App\Shared\Security;

use Illuminate\Contracts\Config\Repository as Config;

/**
 * Release gate for production configuration (ADR-003 test OTP rule C-19, ADR-009 deploy step 3).
 *
 * Pure logic: give it a config repository and the environment name; it returns the list of
 * problems. The artisan command and the deploy pipeline decide what to do with them.
 * Problem messages never include secret values (such as the test OTP code).
 */
final class ProductionConfigCheck
{
    /** Drivers that must never be active in production. */
    private const FORBIDDEN_DRIVERS = [
        'mail.default' => ['log', 'array'],
        'queue.default' => ['sync', 'null'],
        'cache.default' => ['array', 'null'],
        'session.driver' => ['array'],
        'services.sms.driver' => ['log'],
        'services.push.driver' => ['log', 'fake'],
    ];

    public function __construct(
        private readonly Config $config,
        private readonly string $environment,
    ) {}

    public function appliesTo(): bool
    {
        return $this->environment === 'production';
    }

    /** @return list<string> */
    public function problems(): array
    {
        if (! $this->appliesTo()) {
            return [];
        }

        $problems = [];

        if ((bool) $this->config->get('app.debug', false)) {
            $problems[] = 'APP_DEBUG is enabled.';
        }

        if (blank($this->config->get('app.key'))) {
            $problems[] = 'APP_KEY is not set.';
        }

        if ((bool) $this->config->get('otp.test_mode', false)) {
            $problems[] = 'OTP test mode is enabled (OTP_TEST_MODE). It is ignored in production, but must be switched off before release.';
        }

        // ADR-007: health data needs its own key, never APP_KEY.
        $healthKey = $this->config->get('health.key');
        if (! is_string($healthKey) || $healthKey === '') {
            $problems[] = 'HEALTH_DATA_KEY is not set.';
        } elseif ($healthKey === $this->config->get('app.key')) {
            $problems[] = 'HEALTH_DATA_KEY must differ from APP_KEY.';
        }

        foreach (self::FORBIDDEN_DRIVERS as $key => $forbidden) {
            $value = $this->config->get($key);
            if (is_string($value) && in_array($value, $forbidden, true)) {
                $problems[] = "{$key} uses the \"{$value}\" driver, which is not allowed in production.";
            }
        }

        return $problems;
    }
}
