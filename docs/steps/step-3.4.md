# Step 3.4 — Health profile (M2)

Implements `docs/api/health-profile.md` (decisions H1–H10, approved 9 Dec 2026).

## Commands after pulling

```bash
git checkout step-3.4-health-profile && git pull
sail composer install
sail artisan health:key      # once: writes HEALTH_DATA_KEY to .env (separate from APP_KEY)
sail artisan migrate
sail composer check
```

Without `HEALTH_DATA_KEY`, health endpoints answer `SERVER_ERROR` and the production release gate fails.

## What was built

| Area | Files |
| --- | --- |
| Health key (ADR-007) | `config/health.php`, `Shared/Health/{HealthEncrypter, HealthEncrypted}` (cast with `string`, `float`, `int`, `json`), `health:key`, `health:reencrypt` (queued batches on `low`), release gate: key set and different from `APP_KEY` |
| Access log (ADR-007) | `health_access_logs` table, `Shared/Health/{HealthAccessLog, HealthAccessLogger}`; append-only (model refuses updates and deletes) |
| Account deletion groundwork | `Shared/Contracts/UserDataEraser` (tag `user-data-erasers`); `HealthProfileEraser` |
| Consents (Identity) | `ConsentPurpose`, `GrantConsent`, `WithdrawConsent`, synchronous `ConsentWithdrawn` event, `GET/PUT/DELETE /me/consents`, `consents.replaced_at` |
| Health profile module | `app/Modules/HealthProfile`: profile, emergency contacts, catalogue, withdrawal listener, policy, Arabic and English labels |
| Shared | `no-store` middleware; log redaction for the new field names; `OwnedByUser` contract |

## Points to note in review

1. **Super admins no longer bypass ownership policies.** Identity's `Gate::before` let `super_admin` pass every
   policy, including "only the owner may change this device or contact". Records implementing `OwnedByUser`
   (devices, emergency contacts) are now always decided by their policy, as ADR-007 requires.
2. **Owner changes are access-logged** with `actor_type = user` (ADR-007: "changes to it are" logged). The design
   table listed only `staff` and `system`.
3. **No `HealthProfilePolicy`:** the profile endpoints have no ID in the URL and only ever touch the signed-in
   user's row, so there is nothing to authorise. Emergency contacts have a policy (404 for others).
4. **Re-granting a newer consent version** marks the old row `replaced_at` (not withdrawn, which would delete data).
5. **Health key rotation** runs as queued batches; the old key must stay in `HEALTH_DATA_PREVIOUS_KEYS` until
   the `low` queue has finished.

## Still pending (not code)

- Condition list: medical advisor. Allergen list: SFDA labelling rules. Consent texts and versions: legal review.
- Daily export of `health_access_logs` to locked storage and the monthly staff-access report: deployment work (ADR-009).
