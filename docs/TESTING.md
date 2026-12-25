# Testing Strategy (`TESTING.md`)

## Tools & Databases
- **Runner:** PHPUnit 12 (`php artisan test --compact`).
- **Fast suite:** SQLite `:memory:` (default `phpunit.xml`).
- **MySQL integration suite:** Separate `eatts_test` database (never `eatts`!):
  ```bash
  DB_CONNECTION=mysql DB_DATABASE=eatts_test php artisan test --compact
  ```
- **Static & formatting checks:**
  - `npx tsc --noEmit` (strict TypeScript)
  - `npm run build` (Vite production bundle)
  - `vendor/bin/pint --dirty --format agent` (PSR-12 / Laravel style)

## Weekend 1 Test Suites
- `tests/Feature/AuthTest.php`: login, invalid password, logout, public `/register` disabled (404), password reset link, inactive user blocked at login, active session of deactivated user terminated by `EnsureUserIsActive`, login audit log omits passwords.
- `tests/Feature/RoleAuthorizationTest.php`: full policy matrix for `EmployeePolicy`, `DepartmentPolicy`, `AuditLogPolicy` across `Admin`, `Manager`, and `Employee`, plus HTTP refusal checks.
- `tests/Feature/EmployeeManagementTest.php`: Admin creates/updates/deactivates employee with audit trail, role change logged separately, duplicate email/code rejected, self-deactivation blocked, self-manager rejected, Manager sees only team (403 on other teams), Employee sees only self (403 on others), no `DELETE /employees/{id}` route.
- `tests/Feature/AuditLogTest.php`: append-only update/delete guards, recursive secret redaction, Admin viewer access/filtering, Manager/Employee 403.
- `tests/Feature/TimezoneAlignmentTest.php`: UTC app timezone, `Asia/Kolkata` display timezone, and MySQL `@@session.time_zone = '+00:00'` parity when executed against `eatts_test`.

## Pre-Production Requirement
Run full integration and concurrency tests against **MySQL 8.4** before production deployment (covering `lockForUpdate()`, `DATETIME(6)`, `ON DELETE RESTRICT`, and unique `active_flag` constraints).
