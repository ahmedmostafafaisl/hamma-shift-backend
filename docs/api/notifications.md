# Notifications — API design for review

**Status:** approved by the API owner on 10 Dec 2026 (decisions NT1–NT12 as proposed).
**Scope (chosen by the API owner for Step 3.9):** an in-app inbox, push delivery to the user's phones, the user's notification preferences, staff announcements (campaigns) from the dashboard, and one shared way for other modules to notify a user. **SOS alerts are not sent through this module**: SOS (M11) has its own outbox and `sos_notifications` tracking on the `critical` queue (ADR-008); it will reuse only the push contract.
**Decisions it implements:** ADR-002 (ULIDs), ADR-004 (ownership, staff roles), ADR-005 (cursor lists, error envelope), ADR-006 (Arabic and English; sent in the user's `preferred_locale`), ADR-007 (no health data in pushes or logs), ADR-008 (`PushSender` contract, adapters and fakes, `high` queue for transactional push).

App paths are relative to `/api/v1/app`, dashboard paths to `/api/v1/admin` (staff session with 2FA). Errors use the shared envelope.

---

## 1. Kinds of notification

| Category | Examples | Can the user turn it off? | Push? |
| --- | --- | --- | --- |
| `safety` | Heat warning, crowding advice from staff | No | Yes |
| `account` | Signed in on a new phone, phone or email changed | No | Yes |
| `announcements` | Staff campaigns, Ramadan opening hours | Yes (on by default) | Yes |
| `tips` | Healthy-choice tips, new healthy outlets | Yes (**off** by default; opt-in) | Yes |

Every notification lands in the inbox; push is sent only if the user has a phone with a push token and has not turned the category off. Turning a category off stops both inbox and push for new notifications of that category.

**Content rules (NT4).** Title ≤ 80 characters, body ≤ 300, both in Arabic and English (ADR-006). An optional `link` opens a screen in the app: `{"screen": "outlet", "id": "01J…"}` with screens `outlet`, `menu_item`, `diary_day`, `article` (future), `url` (https only). **Push payloads never contain health data or personal data** — they pass through Google and Apple. A notification about something private says only "You have a new message" in the push and keeps the detail in the inbox (`private: true`).

## 2. Data model

| Table | Columns | Notes |
| --- | --- | --- |
| `notifications` | `id` ULID · `user_id` (FK, cascade) · `category` · `type` (e.g. `account.new_device`, `broadcast`) · `title` JSON `{ar,en}` · `body` JSON `{ar,en}` · `link` JSON nullable · `private` bool · `broadcast_id` nullable · `read_at` nullable · `push_status` (`none`, `queued`, `sent`, `failed`, `skipped`) · `created_at` | Index `(user_id, id)` for the cursor and `(user_id, read_at)` for the unread count. Kept 90 days, then pruned (NT7). |
| `notification_preferences` | `user_id` PK · `announcements` bool (default true) · `tips` bool (default false) · timestamps | Missing row = defaults. |
| `broadcasts` | `id` ULID · `category` (`announcements`, `tips`, `safety`) · `title` · `body` · `link` · `audience` JSON (`{"locale": null|"ar"|"en"}`) · `status` (`draft`, `scheduled`, `sending`, `sent`, `cancelled`) · `scheduled_at` nullable · `created_by` · `sent_at` · counts `recipients`, `pushed`, `push_failed` · timestamps | Staff announcements. |

Push tokens stay where they are, in Identity's `user_devices.push_token` (encrypted). Notifications reads and clears them through a new shared contract (`PushTokenRegistry`, implemented by Identity), so it never touches Identity's table directly.

## 3. Push delivery (ADR-008)

- Contract `App\Modules\Notifications\Contracts\PushSender::send(list<PushMessage>): list<PushResult>`; adapters in `app/Integrations/Push`: `log` (local only; refused in production like SMS), `fake` (tests). **The real adapter waits for the vendor (Firebase is assumed in ADR-008, not confirmed) and for its credentials; no package is added in this step (NT1).**
- Transactional notifications (`account`, `safety`, notifications from other modules): one queued job per notification on the **`high`** queue.
- Broadcasts: fan-out job on **`low`**, in chunks of 500 users, so campaigns never delay transactional pushes or SOS.
- A token the provider reports as invalid or unregistered is cleared at once (through the contract). Other errors: 2 retries with backoff; then `push_status = failed`. Logs carry notification and device IDs only, never tokens or texts.
- The push carries the title and body in the user's `preferred_locale` (ADR-006), the notification ID, the link, and the unread count for the app badge.

## 4. App endpoints (signed-in user)

| Method and path | Body / query | Result | Errors |
| --- | --- | --- | --- |
| `GET /me/notifications` | `filter[unread]=1`, cursor, `per_page` ≤ 50 | Newest first, in the request language (falls back to the other language) | — |
| `GET /me/notifications/unread-count` | — | `{count}` | — |
| `POST /me/notifications/{id}/read` | — | 200 notification | 404 for others' notifications |
| `POST /me/notifications/read-all` | — | 204 | — |
| `DELETE /me/notifications/{id}` | — | 204 | 404 for others' |
| `GET /me/notification-preferences` · `PUT` | `announcements`, `tips` (booleans) | Preferences; `safety` and `account` shown as always on | — |
| `PUT /me/devices/current/push-token` (Identity) | `push_token` (≤ 4,096 chars) or `null` to remove | 204 | 404 if the request is not from a device token (website session) |

The website has an inbox but no push in Phase 1 (web push is not in scope, NT9).

## 5. Dashboard endpoints

| Method and path | Permission | Notes |
| --- | --- | --- |
| `GET /broadcasts` · `GET /broadcasts/{id}` | `notifications.send` | Page pagination; counts |
| `POST /broadcasts` | `notifications.send` (`notifications.safety` for category `safety`) | `title`, `body`, `link`, `category`, `audience.locale`, `scheduled_at` (optional, ≥ now + 5 min, ≤ 30 days) |
| `PATCH /broadcasts/{id}` | same | Only while `draft` or `scheduled` |
| `POST /broadcasts/{id}/send` | same | Sends now, or schedules if `scheduled_at` is set; `BROADCAST_NOT_EDITABLE` (409) once sending |
| `POST /broadcasts/{id}/cancel` | same | Only while `scheduled` |
| `POST /broadcasts/{id}/test` | same | Sends to the staff member's own account only (to check the text on a phone) |

Every create, edit, send and cancel goes to the activity log (log `notifications`) with field names only. A scheduler task every minute releases due broadcasts.

**Permissions (NT6):** `notifications.send` for `content_editor` and `admin` (the role table gives content editors "campaigns"); `notifications.safety` (send to everyone, ignoring opt-outs) for `admin` only.

## 6. For other modules

- Shared contract `App\Shared\Contracts\Notifier::notify(string $userId, NotificationMessage $message)`. The message carries category, type, translation key and parameters (rendered once in Arabic and English when stored), link and `private`. Implemented by this module; safe to call inside a transaction (the push job is dispatched after commit).
- **First producer in this step (NT8):** Identity's "signed in on a new phone" and "phone/email changed" notices also go to the inbox and push, in addition to the existing SMS/email notices.
- Later: SOS status changes (M11), alerts (M10), new healthy outlets near the user.

## 7. Privacy and retention

- Notifications are personal data (ADR-007): owner-only, no staff access to individual inboxes; staff see broadcast counts only.
- Inbox entries older than 90 days are pruned daily (NT7); read or not.
- Account deletion: a `NotificationsEraser` deletes the inbox and preferences.

## 8. Decisions to approve

| # | Decision | Proposed |
| --- | --- | --- |
| NT1 | Push vendor | Contract + `log` and `fake` adapters now; the real adapter (Firebase assumed) when the vendor and credentials are confirmed. No package now |
| NT2 | Categories | `safety`, `account` (always on), `announcements` (on by default), `tips` (opt-in) |
| NT3 | Inbox | Every notification is stored in the inbox; push only when the category is on and a push token exists |
| NT4 | Content | Both languages required; title ≤ 80, body ≤ 300; no health or personal data in push payloads; `private` notifications show a neutral push text |
| NT5 | Broadcast audience | Everyone, or everyone with a given language. No location targeting in Phase 1 (we do not track user location) |
| NT6 | Permissions | `notifications.send` for content editors and admins; `notifications.safety` for admins only |
| NT7 | Retention | Inbox entries pruned after 90 days |
| NT8 | First producer | Account security notices from Identity |
| NT9 | Web push | Not in Phase 1; the website shows the inbox |
| NT10 | Quiet hours | None in Phase 1 (pilgrims' schedules vary; broadcasts can be scheduled instead) |
| NT11 | Push token endpoint | `PUT /me/devices/current/push-token` in Identity; Notifications uses a shared `PushTokenRegistry` contract |
| NT12 | No new packages | None needed |

## 9. Delivery

Branch `step-3.9-notifications`, one PR. Tests: inbox and cursor, unread count, read and delete with ownership (404, super admin included), preferences and opt-outs, safety ignoring opt-outs, push job on `high` with the user's language, invalid tokens cleared, no health data in payloads, broadcasts (permissions, schedule, cancel, test send, chunked fan-out on `low`, counts, language audience), log adapter refused in production, pruning, eraser.
