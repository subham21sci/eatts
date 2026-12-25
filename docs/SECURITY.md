# Security Guide (`SECURITY.md`)

## Implemented Controls (Weekend 1)
- **Authentication:** Laravel Fortify session authentication with CSRF protection (`X-XSRF-TOKEN` via Inertia/Axios), login rate limiting (`5/min` per email+IP), and disabled public registration.
- **Active Account Enforcement:** Checked both at login (`Fortify::authenticateUsing`) and on every protected request (`EnsureUserIsActive`). Deactivating an employee immediately deletes their rows from the `sessions` table.
- **Backend Authorization (RBAC + Policies):**
  - Every controller calls `Gate::authorize(...)` or uses Form Request `authorize()`.
  - Employee queries are scoped server-side for Managers (self + direct reports).
  - No `DELETE` route exists for employees or audit logs.
- **Audit Logging & Redaction:** `AuditLogger` logs authentication and employee lifecycle events with UTC timestamps, actor, IP, and user agent, while redacting keys such as `password`, `password_confirmation`, `current_password`, `remember_token`, `token`, `secret`, `api_key`, `api_secret`, `authorization`, and `cookie`.
- **Append-Only Model Guardrails:** `AuditLog` throws `LogicException` on `updating`/`deleting`. Note: this does not replace restricted database user privileges against DBAs.
- **Privacy:** No covert employee surveillance features are implemented or planned.

## Production Hardening Roadmap (Deployment Phase)
- Enforce `SESSION_SECURE_COOKIE=true`, `HttpOnly`, `SameSite=Lax`.
- Add Nginx headers: HSTS, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, CSP.
- Use a least-privilege MySQL app user (no `DROP`/`ALTER`; restricted `UPDATE`/`DELETE` on audit and event tables) plus encrypted off-site backups.
- Run `composer audit` and `npm audit` in CI.
