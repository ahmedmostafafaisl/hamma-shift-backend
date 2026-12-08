# Step 3.2 — Shared kernel (M0)

Everything every module relies on, built once in `app/Shared`. No new Composer packages.

| Piece | ADR | Where |
| --- | --- | --- |
| Error envelope + stable codes, Arabic/English messages | 005, 006 | `app/Shared/Http/ErrorCode.php`, `ApiExceptionRenderer.php`, `app/Shared/Exceptions/`, `lang/{ar,en}/errors.php`, `bootstrap/app.php` |
| Request ID (header, Context, logs, queued jobs) | 005, 009 | `app/Shared/Http/Middleware/AssignRequestId.php` |
| JSON for every `/api/*` request | 005 | `app/Shared/Http/Middleware/ForceJsonResponse.php` |
| Locale from `Accept-Language`, Arabic fallback | 006 | `app/Shared/Http/Middleware/SetLocaleFromRequest.php` |
| Log masking (secrets, phone/email, health data), JSON stdout and security channels | 003, 007, 009 | `app/Shared/Logging/`, `config/logging.php` |
| Durable idempotency in MySQL | 005 | `app/Shared/Http/Middleware/EnsureIdempotency.php`, `app/Shared/Idempotency/`, `config/idempotency.php`, migration `…_create_idempotency_keys_table` |
| Transactional outbox + relay | 008 | `app/Shared/Outbox/`, `config/outbox.php`, migration `…_create_outbox_tables`, `routes/console.php` |
| Queues and Horizon supervisors | 008 | `app/Shared/Queue/Queues.php`, `config/horizon.php` |
| Shared service provider | 001 | `app/Shared/Providers/SharedServiceProvider.php`, `bootstrap/providers.php` |
| PHPStan level 8 | 010 | `phpstan.neon` |

## How modules use it

```php
// Expected client errors: extend ApiException (code, status, translation key, safe details).
final class OtpExpired extends ApiException {
    public function errorCode(): string { return 'OTP_EXPIRED'; }
    public function status(): int { return 422; }
    public function translationKey(): string { return 'identity::errors.OTP_EXPIRED'; }
}

// Idempotent write endpoints (SOS, diary, activity sync): auth first, then the key.
Route::post('sos', CreateSosController::class)->middleware(['auth:sanctum', 'idempotent:sos']);

// Critical events: record in the SAME transaction as the data.
DB::transaction(function () use ($outbox, $sos) {
    $sos->save();
    $outbox->record('sos.requested', 'sos_request', $sos->id, ['sos_request_id' => $sos->id]);
});
// …and register the consumer in config/outbox.php: 'sos.requested' => FanOutSosRequest::class
// (a class extending App\Shared\Outbox\OutboxJob, queueName() = Queues::CRITICAL).
```

## Run it

```bash
git fetch origin && git checkout step-3.2-shared-kernel
sail artisan migrate
sail composer check            # Pint + Larastan level 8 + Pest
```

## Implementation details that refine the ADRs (please confirm)

1. **Idempotency stores only successful (2xx) responses.** Any other response rolls back the endpoint's writes and the key together, so a retry with the same key runs again. ADR-005 described a `processing`/`completed` status column; because the key row is written inside the endpoint's own transaction, a `processing` state is never visible to other requests. `IDEMPOTENCY_IN_PROGRESS` (409, `Retry-After: 1`) is returned when a parallel request with the same key holds the row lock longer than MySQL's lock wait timeout.
2. **Missing or malformed `Idempotency-Key`** → `422 VALIDATION_FAILED` with `details["Idempotency-Key"]`. **Idempotent endpoints require a signed-in user** (keys are per user).
3. **Shared error codes added** beyond the ADR-005 examples: `BAD_REQUEST`, `METHOD_NOT_ALLOWED`, `CONFLICT`, `PAYLOAD_TOO_LARGE`, `UNSUPPORTED_MEDIA_TYPE`, `SERVICE_UNAVAILABLE` (mapped from the HTTP status).
4. **Outbox delivery is at-least-once, processing exactly-once per consumer:** push to the queue first, then mark dispatched; consumers record each message in `outbox_consumptions` in the same transaction as their work. The relay waits 5 s before touching a new message (fast-path window), retries failures with 2–60 s backoff forever, and logs `critical` when any message is older than 30 s.
5. **Horizon:** `supervisor-critical` (queue `critical` only; production 2–4 processes) and `supervisor-main` (`high`, `default`, `low`; production up to 10). Horizon wait alert for `critical` at 5 s.
6. **Logging:** redaction on every file/stream channel; new `stdout_json` (production: `LOG_STACK=stdout_json`) and `security` (production: `LOG_SECURITY_STREAM=php://stdout`) channels.
7. **PHPStan level 8** on `app`, `routes` and our own config files; configs published by packages are excluded.

## Still open

- **Arabic messages for Laravel's built-in validation rules** (`required`, `email` …) are still English. Proposal: write `lang/ar/validation.php` ourselves in the Identity step (no package).
- The signed-in user's `preferred_locale` joins the locale order in Step 3.3 (Identity).
