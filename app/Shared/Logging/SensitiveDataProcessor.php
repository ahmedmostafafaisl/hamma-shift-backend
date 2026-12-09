<?php

declare(strict_types=1);

namespace App\Shared\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * ADR-003 / ADR-007: masks secrets, personal identifiers and health data in log context
 * and extra data, in every environment. Matching is on the array key, case-insensitive,
 * ignoring "_" and "-" (so "access_token", "accessToken" and "Access-Token" all match).
 *
 * It cannot see inside free-text messages: never interpolate these values into a log
 * message string; pass IDs instead.
 */
final class SensitiveDataProcessor implements ProcessorInterface
{
    public const MASK = '[redacted]';

    /** Normalised keys (lower case, no "_" or "-"). */
    private const KEYS = [
        // credentials and secrets
        'password', 'passwordconfirmation', 'currentpassword', 'newpassword',
        'otp', 'otpcode', 'verificationcode', 'testcode', 'recoverycode', 'recoverycodes',
        'token', 'accesstoken', 'refreshtoken', 'plaintexttoken', 'pushtoken', 'devicetoken',
        'authorization', 'cookie', 'setcookie', 'xxsrftoken', 'csrftoken',
        'secret', 'clientsecret', 'apikey', 'twofactorsecret', 'privatekey',
        // personal identifiers
        'phone', 'phonenumber', 'mobile', 'email', 'nationalid', 'iqama', 'passport',
        // health data (ADR-007)
        'conditions', 'chronicconditions', 'allergies', 'medications', 'readings',
        'bloodglucose', 'bloodpressure', 'heartrate', 'medicalsummary', 'healthprofile',
        'weight', 'weightkg', 'height', 'heightcm', 'bmi', 'dietgoal', 'activitylevel', 'birthyear',
        'emergencycontacts', 'healthdatakey',
    ];

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            context: self::redact($record->context),
            extra: self::redact($record->extra),
        );
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitive($key)) {
                $data[$key] = self::MASK;
            } elseif (is_array($value)) {
                $data[$key] = self::redact($value);
            }
        }

        return $data;
    }

    private static function isSensitive(string $key): bool
    {
        return in_array(str_replace(['_', '-'], '', strtolower($key)), self::KEYS, true);
    }
}
