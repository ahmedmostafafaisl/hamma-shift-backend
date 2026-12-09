# Health profile module (M2) — API design for review

**Status:** proposed, waiting for approval of decisions H1–H10 (section 8). No code is written until they are approved.
**Scope (implementation plan, Phase 1):** age, gender, weight, height, BMI, chronic conditions, allergies, medications, diet goal, emergency contacts, consents. Language is already in Identity (`preferred_locale`).
**Decisions it implements:** ADR-007 (health data protection), ADR-001 (module rules), ADR-004 (ownership), ADR-005 (API conventions), ADR-006 (Arabic and English).

All paths are relative to `/api/v1/app` (website + Flutter). All errors use the shared envelope; codes listed are in addition to `VALIDATION_FAILED`, `UNAUTHENTICATED`, `RATE_LIMITED`, `SERVER_ERROR`.

---

## 1. What counts as health data (ADR-007 classes)

| Field | Class | Stored as |
| --- | --- | --- |
| Weight, height | Sensitive health | Encrypted with the **health key** |
| Chronic conditions, allergies, medications | Sensitive health | Encrypted with the health key |
| Diet goal, activity level | Sensitive health (H3) | Encrypted with the health key |
| Birth year, sex | Personal | Plain columns (needed for calorie maths, not health on their own) |
| BMI | Derived | Never stored; computed in the response |
| Emergency contacts (name, phone, relationship) | Personal (a third party's data) | Name and phone encrypted with `APP_KEY` |

Health-key fields are only stored while the `health_profile` consent is active (ADR-007). Birth year and sex need no health consent: the food diary's calorie budget (M7) can use them alone.

## 2. Data model

| Table | Columns | Notes |
| --- | --- | --- |
| `health_profiles` | `user_id` (PK, ULID, FK users, cascade) · `birth_year` nullable · `sex` (`male`/`female`) nullable · `weight_kg` · `height_cm` · `conditions` · `allergies` · `medications` · `diet_goal` · `activity_level` · `health_updated_at` · timestamps | One row per user. Every health column is `text`, encrypted with the health key, nullable. |
| `emergency_contacts` | `id` ULID · `user_id` · `name` (encrypted) · `phone` (encrypted) · `relationship` · `position` · timestamps | Max 5 per user (H6). |
| `health_access_logs` | `id` ULID · `actor_type` (`staff`/`system`) · `actor_id` nullable · `subject_user_id` · `category` (`health_profile`, `sos_snapshot`) · `record_id` · `action` (`read`, `export`, `delete`) · `reason` (endpoint or job) · `request_id` · `ip` · `created_at` | ADR-007 append-only access log, in the shared kernel so SOS (M11) uses it too. The model refuses updates and deletes. |
| `consents` (existing, Identity) | adds purposes `health_profile`, `sos_share`, `emergency_contacts` | No schema change. |

**Why one encrypted row instead of `user_conditions` / `user_allergies` / `user_medications` tables (H2).** Those tables were a Step 1 sketch. A row such as `(user_id, condition = diabetes_type_2)` exposes the condition in clear text unless the code is encrypted too, and encrypted codes can't be indexed or joined anyway. One row with encrypted JSON columns gives the same protection with less code. Nothing in Phase 1 searches across users by condition; Phase 2 analytics must use anonymised exports (ADR-007).

**JSON shapes inside the encrypted columns**

```json
"conditions":  { "codes": ["diabetes_type_2", "hypertension"], "other": "free text, max 300" }
"allergies":   { "codes": ["peanuts", "milk"], "other": "free text, max 300" }
"medications": [ { "name": "Metformin", "dose": "500 mg twice a day" } ]
```

## 3. Lists of conditions and allergens (H4)

Coded lists, so the alerts engine (M10) and allergen warnings on menus (M5) can use them. Each code has Arabic and English labels.

- **Allergens:** the same list M5 will use on menu items. Proposed: the 14 major allergens (cereals containing gluten, crustaceans, eggs, fish, peanuts, soybeans, milk, tree nuts, celery, mustard, sesame, sulphites, lupin, molluscs). **Needs confirmation against the SFDA labelling rules.**
- **Conditions:** proposed starter list: `diabetes_type_1`, `diabetes_type_2`, `hypertension`, `heart_disease`, `kidney_disease`, `asthma`, `copd`, `epilepsy`, `pregnancy`, `celiac_disease`. **Needs the project's medical advisor.**
- Phase 1: lists live in code (enums with translations), served by `GET /health/catalog`. Changing them needs a release. A dashboard editor can come later if the medical advisor needs it.
- `other` free text covers anything not listed. Medications are free text only (no drug database in Phase 1).

## 4. Endpoints

| Method and path | Auth | Body | Result | Errors |
| --- | --- | --- | --- | --- |
| `GET /health/catalog` | Public | — | `{conditions: [{code, label}], allergens: [...], diet_goals: [...], activity_levels: [...], relationships: [...]}` in the request language | — |
| `GET /me/health-profile` | User | — | Profile (section 5) plus `consents` status | — |
| `PUT /me/health-profile` | User | Full profile; omitted fields are cleared | Profile | `CONSENT_REQUIRED` (403, `details.purpose = health_profile`) if any health-key field is sent without the consent |
| `DELETE /me/health-profile` | User | — | 204; removes every health field and birth year and sex | — |
| `GET /me/emergency-contacts` | User | — | List, in `position` order | — |
| `POST /me/emergency-contacts` | User | `name`, `phone`, `relationship` | 201 contact | `CONSENT_REQUIRED` (403, `details.purpose = emergency_contacts`), `EMERGENCY_CONTACT_LIMIT` (422) |
| `PATCH /me/emergency-contacts/{id}` | Owner | any of the above, `position` | Contact | 404 for others' contacts |
| `DELETE /me/emergency-contacts/{id}` | Owner | — | 204 | 404 for others' contacts |
| `GET /me/consents` | User | — | `[{purpose, granted, policy_version, current_version, granted_at}]` for the three health purposes | — |
| `PUT /me/consents/{purpose}` | User | `policy_version` (must be the current one) | 200 consent | `CONSENT_VERSION_OUTDATED` (409) |
| `DELETE /me/consents/{purpose}` | User | — | 204; applies the ADR-007 withdrawal effects (section 6) | — |

`purpose` is one of `health_profile`, `sos_share`, `emergency_contacts`. Neither granting nor withdrawing needs a recent authentication (H8). Withdrawing deletes data, so the apps must ask the user to confirm before calling it.

Responses carrying health data send `Cache-Control: no-store`. None of these endpoints is idempotency-stored, so no health data enters the idempotency table.

## 5. Profile response

```json
{
  "data": {
    "birth_year": 1975,
    "sex": "male",
    "weight_kg": 82.5,
    "height_cm": 171,
    "bmi": 28.2,
    "bmi_category": "overweight",
    "conditions": { "codes": ["diabetes_type_2"], "other": null },
    "allergies": { "codes": ["peanuts"], "other": null },
    "medications": [ { "name": "Metformin", "dose": "500 mg" } ],
    "diet_goal": "lose_weight",
    "activity_level": "light",
    "updated_at": "2026-12-09T10:00:00Z",
    "consents": { "health_profile": true, "sos_share": false, "emergency_contacts": true }
  }
}
```

- Units are metric only (kg, cm); the apps convert for display. Weight 20–300 kg (one decimal), height 100–250 cm, birth year 1900 to this year minus 5.
- `diet_goal`: `lose_weight`, `maintain`, `gain_weight`. `activity_level`: `sedentary`, `light`, `moderate`, `active`.
- BMI uses WHO adult categories and is `null` when weight or height is missing or the user is under 18.
- Free text (`other`, medication names) is stored exactly as typed (ADR-006).

## 6. Consent rules (ADR-007, approved)

| Action | Effect |
| --- | --- |
| Grant `health_profile` | Health-key fields can be saved |
| Withdraw `health_profile` | Every health-key field is hard-deleted at once, in the same transaction as the withdrawal; birth year and sex stay |
| Grant / withdraw `sos_share` | Nothing stored here; the SOS module (M11) reads the consent when it builds a snapshot |
| Withdraw `emergency_contacts` | All emergency contacts are deleted at once |
| Policy version | Each purpose has a current version in config (texts pending legal review). A grant records the version the user saw; when the version changes, `current_version` differs and the app asks again |

Module boundaries (ADR-001): the `consents` table belongs to Identity. Identity gets `GrantConsent` and `WithdrawConsent` actions and dispatches a synchronous `ConsentWithdrawn` event inside the transaction; the Health profile module's listener deletes its data in that same transaction, so a withdrawal never succeeds while the data remains.

## 7. Security controls

- **Health key (ADR-007, approved):** a custom cast `HealthEncrypted` in the shared kernel, using `HEALTH_DATA_KEY` (and `HEALTH_DATA_PREVIOUS_KEYS` for rotation), never `APP_KEY`. The production release gate fails if the key is missing or equal to `APP_KEY`. A queued command `health:reencrypt` re-encrypts rows in batches for rotation.
- **Access log:** the owner reading their own data is not logged (ADR-007); every system or staff read, export or delete is. Phase 1 has no staff reads (H1).
- **Logs:** health field names are already redacted by the log processor; new names (`weight`, `height`, `diet_goal`, emergency contact phones) are added.
- **Ownership:** `HealthProfilePolicy` and `EmergencyContactPolicy` (404 for others' records).
- **Account deletion:** this module implements a `UserDataEraser` (contract in the shared kernel) that deletes its rows. The account-deletion flow that calls all erasers is a separate step (H9).

## 8. Decisions to approve

| # | Decision | Proposed |
| --- | --- | --- |
| H1 | **Dashboard access to health profiles.** The implementation plan said "Dashboard: view only (consent-gated)", but ADR-007 and `AGENTS.md` say staff never read health data except the consented SOS snapshot | Follow ADR-007: **no dashboard view** in Phase 1. Staff see health data only through SOS snapshots (M11) |
| H2 | Storage | One `health_profiles` row with encrypted JSON columns, instead of separate condition, allergy and medication tables (section 2) |
| H3 | Diet goal and activity level | Treated as sensitive health data (encrypted, consent-gated) |
| H4 | Condition and allergen lists | Coded lists in code with Arabic and English labels, plus free text; contents confirmed by the medical advisor and against SFDA rules before launch |
| H5 | Age | Birth year only (not full date of birth): enough for calorie maths and less identifying |
| H6 | Emergency contacts | Up to 5; fields name, phone (any country, E.164), relationship (`spouse`, `parent`, `child`, `sibling`, `relative`, `friend`, `group_leader`, `other`); name and phone encrypted with `APP_KEY` |
| H7 | Birth year and sex without consent | Allowed without `health_profile` consent (personal data, used by the diary's calorie budget) |
| H8 | Recent authentication | Not required to grant or withdraw consents or edit the profile |
| H9 | Scope of this step | Build: profile, emergency contacts, consents, health key and cast, access-log table, eraser contract. Not in this step: account deletion flow and data export (they need every module's eraser; proposed as their own step after M2) |
| H10 | Flutter and website contract | Same endpoints for both; the website uses its session |

## 9. Delivery

- One branch `step-3.4-health-profile`, one PR, same quality bar as Identity: tests for success, validation, 401/403/404, ownership, consent gating, encryption at rest (raw column is not plain text and not readable with `APP_KEY`), and withdrawal deleting data.
