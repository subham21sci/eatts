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

## Implemented Rules (Weekend 2 — Attendance & Breaks)
- **Server-authoritative time:** Clock-in, clock-out, break start/end, and durations are strictly generated on the backend in UTC. Client-supplied timestamps/durations are ignored.
- **Cross-midnight `work_date`:** Derived from server `clocked_in_at` converted to `Asia/Kolkata`; original UTC `DATETIME(6)` timestamps remain preserved.
- **One active attendance session per employee** and **one active break per session**, enforced via DB transaction + `lockForUpdate()` on `employees` + nullable `active_flag` unique index.
- **Clock-out with active break (Option B):** Strictly rejected until the employee manually ends the active break.
- **Correction requests (Option A):** Original `attendance_events` rows are never modified or deleted. `original_*` snapshots remain on `attendance_correction_requests`. Approval appends a `correction_applied` event, records the decision in `approvals`, and updates effective summary columns on `attendance_sessions`.
- **Correction approval authority:** Managers review only direct reports; Admins review any other employee; nobody may approve/reject their own request.

## Approved Rules for Upcoming Modules
- **Task timer rule:** Strictly **one non-ended (`running` or `paused`) task timer per employee**. Switching tasks atomically stops the existing timer and starts the new one while preserving historical sessions and events.
- **Paused time** never counts toward active working duration on a task.
