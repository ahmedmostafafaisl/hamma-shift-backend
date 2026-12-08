# Guidelines for coding agents

Project: Hamma Shift backend API (Laravel 13, PHP 8.4, MySQL 8.4, Redis 7). Read `docs/adr/` before changing anything structural. Decisions there are approved; do not silently change them.

## Hard rules

- Modular monolith (ADR-001): code lives in `app/Modules/{Module}` or `app/Shared`. Controllers stay thin and call one Action or Query. Business logic lives in Actions; Services only for logic shared by several Actions; Queries for complex reads. No repositories or new abstraction layers without a new ADR.
- `app/Shared` never imports from `app/Modules`. Modules use external services only through Contracts.
- Every PHP file declares `strict_types=1`.
- API (ADR-005): routes only under `/api/v1/{app,admin,partner}` through module route files; JSON envelope `{data, meta, links}`; errors `{error: {code, message, details, request_id}}` with stable UPPER_SNAKE codes.
- IDs exposed in the API are ULIDs (ADR-002). Times stored in UTC; business day in `Asia/Riyadh`.
- Arabic and English are both required for translatable fields; stored text is never normalised (ADR-006).
- Health data (ADR-007): encrypted columns, consent-gated, never logged, never readable by staff except the consented SOS snapshot.
- Authentication (ADR-003): the universal test OTP must never work in production; never return or log OTPs, passwords, tokens or health fields.
- No new Composer package without an approved ADR.

## Shared kernel (use it, don't rebuild it)

- Client-facing errors: extend `App\Shared\Exceptions\ApiException`; add the message to the module's `Lang/{ar,en}/errors.php`.
- Idempotent writes (SOS, diary, activity sync): `->middleware(['auth:sanctum', 'idempotent:{scope}'])`. Responses stored by it must not contain health data.
- Critical events: `App\Shared\Outbox\Outbox::record()` inside the same `DB::transaction` as the data; consumers extend `App\Shared\Outbox\OutboxJob`.
- Queue names: `App\Shared\Queue\Queues` (`critical` is for SOS-level work only).
- Never log phone numbers, emails, tokens, OTPs or health fields in a log message string; pass IDs.

## Before you finish

Run `composer check` (Pint, Larastan, Pest on MySQL). Tests never use SQLite. Add or update tests for every behaviour you change: success, validation, 401/403/404, ownership.
