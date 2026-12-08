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

## Before you finish

Run `composer check` (Pint, Larastan, Pest on MySQL). Tests never use SQLite. Add or update tests for every behaviour you change: success, validation, 401/403/404, ownership.
