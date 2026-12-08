<?php

declare(strict_types=1);

namespace Tests\Support\Identity;

use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Sends first-party (stateful) requests like the React website or dashboard and carries the session
 * cookie from one request to the next, as a browser would.
 */
final class DashboardClient
{
    private ?string $sessionId = null;

    public function __construct(private readonly TestCase $test) {}

    /** @param  array<string, mixed>  $data */
    public function json(string $method, string $uri, array $data = []): TestResponse
    {
        app('auth')->forgetGuards();

        $this->test->withCredentials();
        if ($this->sessionId !== null) {
            $this->test->withCookie((string) config('session.cookie'), $this->sessionId);
        }

        $response = $this->test->json($method, $uri, $data, [
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000/',
        ]);

        $cookie = $response->getCookie((string) config('session.cookie'));
        if ($cookie !== null && ! $cookie->isCleared()) {
            $this->sessionId = (string) $cookie->getValue();
        }

        return $response;
    }

    /** @param  array<string, mixed>  $data */
    public function post(string $uri, array $data = []): TestResponse
    {
        return $this->json('POST', $uri, $data);
    }

    public function get(string $uri): TestResponse
    {
        return $this->json('GET', $uri);
    }
}
