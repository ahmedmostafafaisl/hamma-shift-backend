<?php

declare(strict_types=1);

use App\Shared\Logging\SensitiveDataProcessor;
use Illuminate\Support\Facades\Log;

it('attaches the redaction processor to every channel we write to', function (string $channel) {
    $processors = Log::channel($channel)->getLogger()->getProcessors();

    expect(collect($processors)->contains(fn ($p) => $p instanceof SensitiveDataProcessor))->toBeTrue();
})->with(['single', 'daily', 'stderr', 'stdout_json', 'security']);
