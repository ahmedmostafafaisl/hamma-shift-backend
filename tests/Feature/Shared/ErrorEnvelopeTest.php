<?php

declare(strict_types=1);

use App\Shared\Exceptions\ApiException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

/*
 * ADR-005: every API error uses {"error": {code, message, details, request_id}}.
 */

beforeEach(function () {
    Route::middleware('api')->prefix('api/v1/app/_test')->group(function () {
        Route::post('validate', fn (Request $request) => $request->validate(['name' => ['required', 'string']]));
        Route::get('unauthenticated', fn () => throw new AuthenticationException);
        Route::get('forbidden', fn () => throw new AuthorizationException);
        Route::get('missing-model', fn () => throw new ModelNotFoundException);
        Route::get('throttled', fn () => throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => '30']));
        Route::get('crash', fn () => throw new RuntimeException('SELECT secret FROM users'));
        Route::get('custom', fn () => throw new class(['seat' => 'A1']) extends ApiException {
            public function errorCode(): string
            {
                return 'TEST_CUSTOM_CODE';
            }

            public function status(): int
            {
                return 409;
            }
        });
    });
});

function expectEnvelope(TestResponse $response, int $status, string $code): void
{
    $response->assertStatus($status)
        ->assertJsonStructure(['error' => ['code', 'message', 'details', 'request_id']])
        ->assertJsonPath('error.code', $code);

    expect($response->json('error.request_id'))->toBe($response->headers->get('X-Request-Id'))
        ->and($response->json('error.message'))->toBeString()->not->toStartWith('errors.');
}

it('returns NOT_FOUND for unknown API routes', function () {
    expectEnvelope($this->getJson('/api/v1/app/does-not-exist'), 404, 'NOT_FOUND');
});

it('returns VALIDATION_FAILED with field details', function () {
    $response = $this->postJson('/api/v1/app/_test/validate', []);

    expectEnvelope($response, 422, 'VALIDATION_FAILED');
    expect($response->json('error.details.name'))->toBeArray()->not->toBeEmpty();
});

it('maps framework exceptions to stable codes', function (string $path, int $status, string $code) {
    expectEnvelope($this->getJson("/api/v1/app/_test/{$path}"), $status, $code);
})->with([
    ['unauthenticated', 401, 'UNAUTHENTICATED'],
    ['forbidden', 403, 'FORBIDDEN'],
    ['missing-model', 404, 'NOT_FOUND'],
    ['throttled', 429, 'RATE_LIMITED'],
    ['crash', 500, 'SERVER_ERROR'],
]);

it('returns METHOD_NOT_ALLOWED for the wrong verb', function () {
    expectEnvelope($this->getJson('/api/v1/app/_test/validate'), 405, 'METHOD_NOT_ALLOWED');
});

it('keeps Retry-After on rate-limited responses', function () {
    $this->getJson('/api/v1/app/_test/throttled')->assertHeader('Retry-After', '30');
});

it('never leaks exception messages, SQL or debug data outside local', function () {
    $response = $this->getJson('/api/v1/app/_test/crash');

    expect($response->getContent())->not->toContain('SELECT secret')
        ->and($response->json('error.details'))->toBe([]);
});

it('adds debug details only when debug is on in the local environment', function () {
    app()->detectEnvironment(fn () => 'local');
    config(['app.debug' => true]);

    $response = $this->getJson('/api/v1/app/_test/crash');

    expect($response->json('error.details.debug.exception'))->toBe(RuntimeException::class);
});

it('renders module exceptions with their own code, status and details', function () {
    $response = $this->getJson('/api/v1/app/_test/custom');

    expectEnvelope($response, 409, 'TEST_CUSTOM_CODE');
    expect($response->json('error.details.seat'))->toBe('A1');
});

it('writes messages in Arabic by default and English on request', function () {
    $arabic = $this->getJson('/api/v1/app/does-not-exist');
    $english = $this->getJson('/api/v1/app/does-not-exist', ['Accept-Language' => 'en']);

    expect($arabic->json('error.message'))->toBe(trans('errors.NOT_FOUND', [], 'ar'))
        ->and($english->json('error.message'))->toBe(trans('errors.NOT_FOUND', [], 'en'))
        ->and($arabic->json('error.message'))->not->toBe($english->json('error.message'));
});

it('answers JSON on the API even when the client asks for HTML', function () {
    $this->get('/api/v1/app/does-not-exist', ['Accept' => 'text/html'])
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('error.code', 'NOT_FOUND');
});
