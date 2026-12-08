<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::middleware('api')->prefix('api/v1/app/_test')->group(function () {
        Route::get('context', fn () => ['request_id' => Context::get('request_id'), 'locale' => app()->getLocale()]);
    });
});

const ULID_PATTERN = '/^[0-9A-HJKMNP-TV-Z]{26}$/';

describe('request ID (ADR-005)', function () {
    it('generates a ULID when the client sends none', function () {
        $response = $this->getJson('/api/v1/app/_test/context');

        expect($response->headers->get('X-Request-Id'))->toMatch(ULID_PATTERN)
            ->and($response->json('request_id'))->toBe($response->headers->get('X-Request-Id'));
    });

    it('keeps a valid client request ID', function () {
        $this->getJson('/api/v1/app/_test/context', ['X-Request-Id' => 'flutter-1234_abc.9'])
            ->assertHeader('X-Request-Id', 'flutter-1234_abc.9')
            ->assertJsonPath('request_id', 'flutter-1234_abc.9');
    });

    it('replaces an unsafe or too short client request ID', function (string $incoming) {
        $response = $this->getJson('/api/v1/app/_test/context', ['X-Request-Id' => $incoming]);

        expect($response->headers->get('X-Request-Id'))->toMatch(ULID_PATTERN);
    })->with(['short', 'has spaces in it', '<script>alert(1)</script>', str_repeat('a', 65)]);
});

describe('locale (ADR-006)', function () {
    // Laravel's test client sends "en-us,en;q=0.5" unless told otherwise, so "no header" is sent as empty.
    it('picks the locale from Accept-Language, falling back to Arabic', function (string $header, string $expected) {
        $this->getJson('/api/v1/app/_test/context', ['Accept-Language' => $header])
            ->assertJsonPath('locale', $expected)
            ->assertHeader('Content-Language', $expected);
    })->with([
        'no header' => ['', 'ar'],
        'Arabic' => ['ar', 'ar'],
        'English' => ['en', 'en'],
        'English with region and weights' => ['en-US,en;q=0.9', 'en'],
        'Arabic with region' => ['ar-SA', 'ar'],
        'unsupported language' => ['fr', 'ar'],
        'unsupported first, English second' => ['fr-FR,en;q=0.5', 'en'],
    ]);

    it('tells caches that responses vary by language', function () {
        $vary = $this->getJson('/api/v1/app/_test/context')->headers->get('Vary');

        expect((string) $vary)->toContain('Accept-Language');
    });
});
