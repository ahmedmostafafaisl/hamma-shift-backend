<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use Illuminate\Contracts\Foundation\Application;

/**
 * C-19: the universal test OTP.
 *
 * Accepted only when OTP_TEST_MODE is on AND the environment is one of ALLOWED_ENVIRONMENTS.
 * The environment list is a constant in code, never configuration: in production this returns
 * false before even reading the configured code.
 */
final class TestOtp
{
    public const ALLOWED_ENVIRONMENTS = ['local', 'testing', 'staging'];

    public function __construct(private readonly Application $app) {}

    public function accepts(string $code): bool
    {
        if (! in_array($this->app->environment(), self::ALLOWED_ENVIRONMENTS, true)) {
            return false;
        }

        if (config('otp.test_mode') !== true) {
            return false;
        }

        $testCode = config('otp.test_code');

        return is_string($testCode)
            && preg_match('/^\d{6}$/', $testCode) === 1
            && hash_equals($testCode, $code);
    }
}
