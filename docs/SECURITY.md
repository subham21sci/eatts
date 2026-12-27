# Security Guide (`SECURITY.md`)

## Implemented Controls (Weekend 1–5 & RBAC-2)
- **Authentication:** Laravel Fortify session authentication with CSRF protection (`X-XSRF-TOKEN` via Inertia/Axios), login rate limiting (`5/min` per email+IP), and disabled public registration.
- **Active Account Enforcement:** Checked both at login (`Fortify::authenticateUsing`) and on every protected request (`EnsureUserIsActive`). Deactivating an employee immediately deletes their rows from the `sessions` table.
- **Backend Authorization (RBAC + Policies):**
  - Built on **Spatie Laravel Permission v8.6.7** with custom `App\Models\Role` and `App\Models\Permission` models (no global active scopes).
  - Every controller calls `Gate::authorize(...)` or uses Form Request `authorize()`.
  - Employee queries are scoped server-side for Managers (self + direct reports).
  - No `DELETE` route exists for employees, roles, permissions, or audit logs.
- **Audit Logging & Redaction:** `AuditLogger` logs authentication, employee lifecycle, and RBAC bootstrap events with UTC timestamps, actor, IP, and user agent, while redacting keys such as `password`, `password_confirmation`, `current_password`, `remember_token`, `token`, `secret`, `api_key`, `api_secret`, `authorization`, and `cookie`.
- **Append-Only Model Guardrails:** `AuditLog` throws `LogicException` on `updating`/`deleting`. Note: this does not replace restricted database user privileges against DBAs.
- **Privacy:** No covert employee surveillance features are implemented or planned.

## Dynamic RBAC Foundation & Super Admin Bootstrap (RBAC-2)

### Protected System Roles
- Predefined system roles (`is_system = true`, `guard_name = 'web'`): `super_admin`, `admin`, `manager`, `employee`.
- System roles must never be physically deleted or renamed.
- `super_admin` (`Super Admin`) holds all active application permissions plus the 11 RBAC management permissions (`roles.{view,create,edit,deactivate}`, `permissions.{view,create,edit,deactivate}`, `user_access.{view,manage}`, `access_history.view`).
- The existing `admin`, `manager`, and `employee` roles do **not** receive RBAC management permissions automatically.
- `RolesAndPermissionsSeeder` is strictly idempotent and non-destructive: it backfills missing metadata only and never calls `syncPermissions()` on existing roles. `DatabaseSeeder` never assigns `super_admin` and never overwrites existing multi-role or direct permission assignments.

### Active / Inactive Role & Permission Resolution
- Custom `App\Models\Role` and `App\Models\Permission` do **not** apply global active scopes, keeping inactive records visible for administration, historical traceability, and reactivation.
- `App\Models\User` centralizes active-only authorization resolution across `hasRole()`, `hasAnyRole()`, `hasPermissionTo()`, `hasDirectPermission()`, `hasPermissionViaRole()`, `getPermissionsViaRoles()`, `getAllPermissions()`, `getRoleNames()`, and Laravel's `can()`.
- Effective permissions = **active direct permissions** ∪ **active permissions inherited via active roles**.
- Deactivating a permission blocks **both** role-inherited and direct grants. Direct grants cannot override an inactive permission.
- Raw `$user->roles` and `$user->permissions` Eloquent relationships remain unfiltered for audit and administration screens.

### Role Lifecycle & Management Controls (RBAC-3)
- Managed under `/access-control/roles` with strict permission checks (`roles.view`, `roles.create`, `roles.edit`, `roles.deactivate`) via `RolePolicy` — no blanket `Gate::before()` bypass.
- **No physical deletion:** No `DELETE` route exists; `RolePolicy::delete()` always returns `false`.
- **Technical name & guard immutability:** `name` (`^[a-z][a-z0-9_]*$`, excluding reserved system role names) and `guard_name` (`web`) cannot be modified after creation.
- **Protected system roles:** Only an active `super_admin` can update metadata or adjust permissions on system roles (`admin`, `manager`, `employee`, `super_admin`). System roles cannot be deactivated. Permissions cannot be removed from `super_admin`.
- **Delegation & inactive permission guards:** Inactive permissions cannot be newly assigned to any role. Non-Super-Admin editors cannot newly assign RBAC management permissions or permissions they do not effectively hold.
- **Transaction & cache safety:** All mutations run inside `DB::transaction()` with row locking (`lockForUpdate()`), write before/after records to `audit_logs` (`role.created`, `role.updated`, `role.permissions_updated`, `role.deactivated`, `role.reactivated`), and invalidate Spatie's permission cache via `DB::afterCommit()`.

### Permission Lifecycle & Management Controls (RBAC-4)
- Managed under `/access-control/permissions` with strict permission checks (`permissions.view`, `permissions.create`, `permissions.edit`, `permissions.deactivate`) via `PermissionPolicy` — no blanket `Gate::before()` bypass.
- **No physical deletion:** No `DELETE` route exists; `PermissionPolicy::delete()` always returns `false`.
- **Technical name & guard immutability:** `name` (`module.action`, `^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$`) and `guard_name` (`web`) cannot be changed after creation.
- **Protected system permissions:** Only an active `super_admin` can edit metadata on system permissions (`is_system = true`). System permissions cannot be deactivated.
- **Preservation & cache safety:** Deactivating a custom permission sets `is_active = false`, preserves all `role_has_permissions` and `model_has_permissions` rows, revokes both role-inherited and direct access immediately, writes before/after records to `audit_logs` (`permission.created`, `permission.updated`, `permission.deactivated`, `permission.reactivated`), and invalidates Spatie's cache via `DB::afterCommit()`.

### User Role & Direct Permission Assignment (RBAC-5)
- Managed under `/access-control/users` via `UserAccessPolicy` (`user_access.view`, `user_access.manage`).
- Ordinary Employee Edit (`/employees/{employee}/edit`) no longer changes or overwrites role assignments; it displays assigned roles read-only with a link to **Manage Access**.
- **Additive direct permissions:** Direct grants combine with active role-inherited permissions. Revoking a direct permission never alters `role_has_permissions` or inherited access.
- **Last Super Admin protection:** `SyncUserRolesAction` locks active `super_admin` holders (`SELECT ... FOR UPDATE`) inside a DB transaction and blocks removing `super_admin` from the last active Super Admin account.
- **Delegation protection:** Only an active `super_admin` can grant/revoke `super_admin`. Non-Super-Admin managers cannot assign roles or direct permissions that include RBAC management permissions or permissions they do not effectively hold.
- **Inactive assignment protection:** Inactive roles and inactive permissions cannot be newly assigned/granted; existing untouched historical assignments remain stored.
- **Audit & cache:** Logs `user_access.roles_updated` and `user_access.direct_permissions_updated` with before/after diffs and flushes Spatie's permission cache via `DB::afterCommit()`.

### Super Admin Authorization & Account Protection (RBAC-6)
- **Invariant-safe `Gate::before` (`AppServiceProvider`):** Active `super_admin` users (`is_active = true && isSuperAdmin()`) automatically pass **dot-notation permission checks** (e.g. `roles.view`, `employees.update`) independently of editable `role_has_permissions` rows. CamelCase **Policy methods** (`delete`, `update`, `review`, `deactivate`, `archive`, etc.) are intentionally **not** bypassed so domain invariants (no physical deletes, append-only audit logs, immutable attendance/timers, no self-approval, protected system roles/permissions) remain enforced.
- **Last Super Admin guard (`SuperAdminGuard`):** Both `SyncUserRolesAction` and `DeactivateEmployeeAction` lock active `super_admin` holders (`SELECT ... FOR UPDATE`) inside a DB transaction to prevent removing or deactivating the last active Super Admin account (including concurrently).
- **Non-Super-Admin restriction:** Standard Admins cannot deactivate a Super Admin account (`EmployeePolicy::deactivate` and `DeactivateEmployeeAction`).
- **Frontend shared auth props (`HandleInertiaRequests`):** Shares active `roles`, readable `roleLabels`, `isSuperAdmin`, and effective active `permissions` only. Inactive roles never appear in shared props or authorization checks.

### Access History Viewer (RBAC-7)
- Managed under `/access-control/history`, protected by `access_history.view`.
- Reuses the existing append-only `audit_logs` table scoped strictly to `role.*`, `permission.*`, `user_access.*`, and `employee.role_changed` events.
- Supports filtering by event type, actor (including `System CLI` for `actor_user_id = NULL`), entity (`Role`, `Permission`, `User`, `Employee`), and IST date range converted to UTC.

### Permission Cache Behavior
- Spatie caches permissions and their role relations under `spatie.permission.cache` in Laravel's default cache store (`database` in local development).
- Custom role/permission attributes (`is_active`, `is_system`, `display_name`, `description`, `module`) are included in the cache payload.
- Every RBAC mutation must invalidate only Spatie's permission cache via `app(PermissionRegistrar::class)->forgetCachedPermissions()` **after** the database transaction commits (`DB::afterCommit`). Do not clear the entire application cache unnecessarily.

### Super Admin Bootstrap Account & Command
- **Designated bootstrap email:** `superadmin@subhamsci.in` (hardcoded in `BootstrapSuperAdminCommand`).
- **No fallback account:** The command refuses arbitrary email arguments and will **never** assign `super_admin` to `admin@eatts.local` or any other account.
- **Prerequisites before running:**
  1. The user account for `superadmin@subhamsci.in` must already exist in `users` (created via the secure account-management process — never with a fabricated password in code or seeders).
  2. The email must uniquely match exactly one row in `users`.
  3. The account must have `is_active = true`.
  4. The protected `super_admin` role (`web` guard) must exist, be active, and be marked `is_system = true`.
- **Execution:**
  ```bash
  # Interactive (prompts for explicit confirmation)
  php artisan app:bootstrap-super-admin

  # Non-interactive / automation (requires explicit --force safeguard)
  php artisan app:bootstrap-super-admin --no-interaction --force
  ```
- **System-Initiated CLI Audit Actor Convention:** `audit_logs.actor_user_id` is a nullable FK referencing `users.id` (`ON DELETE RESTRICT`). System-initiated CLI operations record `actor_user_id = null`, `new_values.actor_kind = "system_cli"`, and `new_values.source = "artisan:app:bootstrap-super-admin"` so automated/console actions are never misattributed to a human user account.
- **Behavior:** Displays the target account summary (without sensitive fields), requires explicit interactive confirmation (or `--force` in non-interactive mode — otherwise aborts with exit code `1`), locks the user row inside a DB transaction, attaches `super_admin` with `syncWithoutDetaching()` (preserving existing roles and direct permissions), records `user_access.super_admin_bootstrapped` in `audit_logs`, and invalidates the permission cache after commit. Safe to re-run (idempotent).

### Emergency Super Admin Recovery Procedure
If all active Super Admin accounts become inaccessible (locked out, lost credentials, or inadvertently deactivated in an external emergency):
1. Obtain documented operational approval from the system owner and connect via authenticated server shell access (never via an unauthenticated HTTP route).
2. Verify the target account exists and is the authorized owner account in `users` (confirm email, active status, and identity out of band).
3. If the account was deactivated, restore `is_active = true` and `deactivated_at = null` via controlled SQL/Tinker inside a transaction and log the action in `audit_logs`.
4. Confirm the `super_admin` role row exists with `is_active = true`, `is_system = true`, and `guard_name = 'web'`.
5. Run `php artisan app:bootstrap-super-admin` (for `superadmin@subhamsci.in`) or, if recovering a different authorized successor account, perform a documented, transaction-wrapped assignment with an accompanying `audit_logs` entry and `app(PermissionRegistrar::class)->forgetCachedPermissions()`.
6. Immediately rotate credentials for the recovered account, verify login, and inspect `audit_logs` to confirm complete traceability.
7. Never roll back `2026_12_27_065437_backfill_dynamic_rbac_metadata_and_super_admin_role` in production to undo an assignment; its `down()` method is intentionally a no-op so protected role records and assignments cannot be silently destroyed.

## Production Hardening Roadmap (Deployment Phase)
- Enforce `SESSION_SECURE_COOKIE=true`, `HttpOnly`, `SameSite=Lax`.
- Add Nginx headers: HSTS, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, CSP.
- Use a least-privilege MySQL app user (no `DROP`/`ALTER`; restricted `UPDATE`/`DELETE` on audit and event tables) plus encrypted off-site backups.
- Run `composer audit` and `npm audit` in CI.
