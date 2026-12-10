# Step 3.9 — Notifications

Implements `docs/api/notifications.md` (decisions NT1–NT12, approved 10 Dec 2026).

## Commands after pulling

```bash
git checkout step-3.9-notifications && git pull
composer install
php artisan migrate
composer check
```

`.env`: add `PUSH_DRIVER=log` (already in `.env.example`). Keep the scheduler running locally (`php artisan schedule:work`) to release scheduled announcements, and a queue worker for `high` and `low`.

## What was built

| Area | Files |
| --- | --- |
| Shared | `Contracts/Notifier` + `Notifications/NotificationMessage` (notify a user from any module), `Contracts/PushTokenRegistry` + `Notifications/PushTarget` |
| Identity | `PUT /me/devices/current/push-token`; `DevicePushTokens` (the registry); account notices to the inbox: sign-in on a new phone, phone or email changed (NT8) |
| Integrations | `Push/LogPushSender` (local), `Push/FakePushSender` (tests); both refused in production and flagged by the release gate |
| Module | `app/Modules/Notifications`: inbox, unread count, read/delete, preferences, push delivery on `high`, staff announcements with schedule, cancel and test send, chunked fan-out on `low`, pruning after 90 days, eraser |

## Points to note in review

1. **New-phone notice.** It is sent whenever a device token is issued for a phone ID the account has not used before (also an existing account's first phone), and not for brand-new accounts. The new phone itself has no push token yet at that moment, so only the user's other phones get the push.
2. **Test sends** go to the staff member's inbox as an `account` notification, so their own preferences never block the check.
3. **Push status per inbox entry:** `sent` if at least one phone accepted it, `failed` if every phone failed, `none` without a phone with a token.
4. **One phone, two accounts.** Registering a push token removes the same token from another account's record of the same phone, so the second user never receives the first user's pushes.
5. **Broadcast retries.** A fan-out chunk runs once (`tries = 1`); the unique (broadcast, user) index makes a re-run safe for the inbox, and avoids a second push to the same user.
6. **Error code added:** `BROADCAST_NOT_EDITABLE` (409).

## Still open (not blocking)

- Push vendor (Firebase assumed) and its credentials (NT1): then the real adapter.
- Earlier items: barcode vendor, SFDA allergen list, S3 package approval, evidence endpoint confirmation, medical sign-off on the calorie budget.
