<?php

declare(strict_types=1);

use App\Shared\Logging\SensitiveDataProcessor;
use Monolog\Level;
use Monolog\LogRecord;

function logRecord(array $context, array $extra = []): LogRecord
{
    return new LogRecord(
        datetime: new DateTimeImmutable,
        channel: 'test',
        level: Level::Info,
        message: 'test message',
        context: $context,
        extra: $extra,
    );
}

it('masks secrets, identifiers and health data in context and extra', function () {
    $record = (new SensitiveDataProcessor)(logRecord(
        context: [
            'password' => 'hunter2',
            'otp' => '123456',
            'Access-Token' => 'abc',
            'phone_number' => '+966501234567',
            'email' => 'a@example.com',
            'medications' => ['metformin'],
        ],
        extra: ['authorization' => 'Bearer xyz'],
    ));

    foreach (['password', 'otp', 'Access-Token', 'phone_number', 'email', 'medications'] as $key) {
        expect($record->context[$key])->toBe(SensitiveDataProcessor::MASK);
    }
    expect($record->extra['authorization'])->toBe(SensitiveDataProcessor::MASK);
});

it('masks nested values', function () {
    $record = (new SensitiveDataProcessor)(logRecord(['request' => ['body' => ['otpCode' => '1234', 'name' => 'Ali']]]));

    expect($record->context['request']['body']['otpCode'])->toBe(SensitiveDataProcessor::MASK)
        ->and($record->context['request']['body']['name'])->toBe('Ali');
});

it('keeps safe operational fields such as IDs and error codes', function () {
    $context = ['user_id' => '01JF0000000000000000000000', 'code' => 'NOT_FOUND', 'request_id' => 'abc-12345', 'status' => 404];

    expect((new SensitiveDataProcessor)(logRecord($context))->context)->toBe($context);
});

it('never changes the message text', function () {
    expect((new SensitiveDataProcessor)(logRecord(['password' => 'x']))->message)->toBe('test message');
});
