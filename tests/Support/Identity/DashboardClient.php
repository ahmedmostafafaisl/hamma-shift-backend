<?php

declare(strict_types=1);

namespace Tests\Support\Identity;

use App\Modules\Identity\Models\User;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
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
        // The test app is reused between requests: drop cached guards and the in-memory session
        // attributes so each request sees only what its own session cookie holds.
        app('auth')->forgetGuards();
        app('session')->driver()->flush();

        $this->test->withCredentials();
        $this->test->withCookie((string) config('session.cookie'), $this->sessionId ?? '');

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

    /**
     * Full dashboard sign-in (password + TOTP). Gives the user a confirmed 2FA secret if needed.
     */
    public function signIn(User $user, string $password = 'Password123'): self
    {
        $google2fa = app(Google2FA::class);

        if (! $user->hasTwoFactorEnabled()) {
            $user->forceFill(['two_factor_secret' => $google2fa->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
        }

        $this->post('/api/v1/admin/auth/login', ['email' => $user->email, 'password' => $password])->assertOk();
        $this->post('/api/v1/admin/auth/two-factor/challenge', [
            'code' => $google2fa->oathTotp((string) $user->two_factor_secret, intdiv(now()->getTimestamp(), 30)),
        ])->assertOk();

        return $this;
    }

    /** @param  array<string, mixed>  $data */
    public function patch(string $uri, array $data = []): TestResponse
    {
        return $this->json('PATCH', $uri, $data);
    }

    /** @param  array<string, mixed>  $data */
    public function put(string $uri, array $data = []): TestResponse
    {
        return $this->json('PUT', $uri, $data);
    }

    public function delete(string $uri): TestResponse
    {
        return $this->json('DELETE', $uri);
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
