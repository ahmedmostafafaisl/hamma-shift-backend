# Step 3.3c — Identity: staff management

Builds the proposal approved at the end of `docs/steps/step-3.3b.md`.

## Commands after pulling

```bash
git checkout step-3.3c-staff && git pull
sail composer install
sail artisan migrate        # no new migrations
sail composer check
```

## Endpoints (`/api/v1/admin`, dashboard sessions with 2FA)

| Method and path | Permission | Notes |
| --- | --- | --- |
| `GET /staff` | `staff.manage` | `role`, `search` (name or email), `per_page` (≤ 100); paginated `{data, meta, links}` |
| `POST /staff` | `staff.manage` | `name`, `email`, `roles[]` → `201`; creates the account or adds roles to the existing one; queues an invitation email |
| `PATCH /staff/{id}` | `staff.manage` | `name`, `roles[]` (replaces the staff roles), `status` (`active`/`disabled`); disabling signs out every device and session |
| `DELETE /staff/{id}/roles` | `staff.manage` | Back to a normal app user; dashboard sessions end |
| `POST /staff/{id}/two-factor/reset` | `two_factor.reset` | Clears 2FA, ends dashboard sessions, emails the person, audited |
| `GET /roles` | `roles.manage` | Roles with permissions; `super_admin` shown as not editable |
| `PUT /roles/{name}/permissions` | `roles.manage` | Replaces the permissions; `super_admin` is a 404 (it has everything) |

A user without a staff role is a 404 on `/staff/{id}`. New error codes: `STAFF_ALREADY_EXISTS` (409),
`CANNOT_CHANGE_OWN_ACCESS` (403), `ROLE_REQUIRES_SUPER_ADMIN` (403), `LAST_SUPER_ADMIN` (422).

## Rules (apply to super admins too)

- Only a `super_admin` grants or removes `admin`/`super_admin`.
- Nobody changes their own roles or status (renaming yourself is allowed).
- The last active `super_admin` cannot be disabled or demoted (checked under a row lock).
- Every change is written to the activity log (`log_name = staff`) with IDs and role names only.

## Points to confirm in review

1. **Invitation without a code or link.** The email tells the person to use "Forgot password" on the
   dashboard. To make that work, `password/forgot` by email now accepts an active account whose email is not
   yet verified (only invited staff are in that state), and a reset by email marks the email verified.
2. **Admins cannot manage people who hold `admin` or `super_admin`** (for example disable another admin),
   not just grant those roles. Without this an admin could disable a super admin.
3. **Taking over a never-verified email sign-up** activates it and clears its password, since whoever
   registered it may not own the email.
4. **Staff role sets are replaced** by `PATCH roles[]`; every account also keeps the `user` role.
