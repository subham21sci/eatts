# Business Rules (`BUSINESS_RULES.md`)

## Implemented Rules (Weekend 1)
1. **No public registration:** Only Admins can provision employee accounts.
2. **Deactivation over deletion:** Employees cannot be deleted; deactivation sets `is_active = false` and UTC `deactivated_at` on both `employees` and `users`, revokes database sessions, and blocks future logins.
3. **No self-deactivation:** Admins cannot deactivate their own account.
4. **No self-management loop:** An employee cannot be assigned as their own reporting manager.
5. **Role visibility:**
   - `Admin`: views/creates/updates/deactivates employees (except self-deactivation) and views audit logs.
   - `Manager`: views self and direct reports; cannot create/edit/deactivate employees or view audit logs.
   - `Employee`: views only their own profile; cannot list employees, mutate records, or view audit logs.
6. **Audit integrity:** `AuditLog` entries are append-only and automatically redact sensitive keys (`password`, `token`, `secret`, `api_key`, etc.).
7. **Server UTC time:** Authoritative timestamps are always stored in UTC; displayed in `Asia/Kolkata`.

## Approved Rules for Upcoming Modules
- **Attendance cross-midnight rule:** `work_date` is derived from the server clock-in timestamp converted to `Asia/Kolkata`, while original UTC `DATETIME(6)` timestamps remain preserved.
- **One active attendance session per employee** and **no overlapping breaks** (enforced via transaction + `lockForUpdate()` + nullable `active_flag` unique index).
- **Task timer rule:** Strictly **one non-ended (`running` or `paused`) task timer per employee**. Switching tasks atomically stops the existing timer and starts the new one while preserving historical sessions and events.
- **Paused time** never counts toward active working duration on a task.
- **Corrections** create separate records and linked corrective events; original events remain untouched.
