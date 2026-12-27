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

## Implemented Rules (Weekend 3 — Projects, Tasks & Assignments)
- **Strict Manager scope:** Admins manage all projects and tasks; Managers see/manage **only** projects they created or are active members of.
- **Membership-gated assignment:** Only active project members may be assigned tasks inside that project.
- **Safe member removal (Option A):** Removing a project member is blocked while they hold open assigned tasks (`todo`/`in_progress`/`blocked`) in that project.
- **History preservation:** Projects are archived (never deleted); removed members and unassigned task rows preserve timestamps (`removed_at`/`unassigned_at`) with `active_flag = NULL`; `task_status_histories` is append-only.
- **Task status workflow:** Assigned employees may transition between `todo`, `in_progress`, `blocked` (note required), and `completed`. Only Admin/Manager (with project access) may `cancel` or **reopen** closed tasks. Employees cannot modify task details, `estimated_hours`, or assignments.

## Implemented Rules (Weekend 4 — Task Time Tracking)
- **Strictly one non-ended timer per employee:** Both `running` and `paused` sessions hold `active_flag = 1`, enforced via DB transaction + `lockForUpdate()` on `employees` + `UNIQUE (employee_id, active_flag)`.
- **Independent of attendance (Option A):** Starting/resuming a timer does not require clocking in.
- **Trackable task gate:** Only actively assigned `todo` or `in_progress` tasks in non-archived projects can be tracked (`blocked`, `completed`, `cancelled`, and `archived` projects are rejected).
- **Authoritative UTC backend math:** Client timestamps/durations are ignored. `running` = `accumulated_seconds + current_segment`; `paused` = `accumulated_seconds` (paused time never accumulates); `stopped` = finalized `total_duration_seconds`.
- **Atomic switch task:** Validates target task **before** stopping the active timer inside a single `DB::transaction()`; failure rolls back with the original timer intact. Returning to a previous task always creates a new session.
- **History & immutability:** `task_time_events` is append-only; no edit or delete endpoints exist on time sessions or events.

## Implemented Rules (Weekend 5 — Daily Reports, Reporting & Reconciliation)
- **One daily report per employee per `work_date`** (`UNIQUE (employee_id, work_date)`). Non-task activities (meetings, discussions, training) do not require a task or timer.
- **Multi-round approval history:** Reuses existing polymorphic `approvals` table (`morphMany`). Submitted/approved reports are read-only; `changes_requested` requires a comment and re-enables editing & resubmission. No self-approval.
- **Untracked time reconciliation:** `untracked_seconds = net_attendance_seconds - tracked_task_seconds`. Signed value preserved (never silently clamped to zero). Discrepancies (`exceeds_attendance`) and overlapping intervals (`has_overlap`) are flagged neutrally — never a productivity score.
- **No fabricated schedule penalties:** Late arrivals and early departures are omitted until real `work_schedules` and policies exist.
- **CSV exports:** Reuses exact report authorization & filters and neutralizes spreadsheet formula injection (`=`, `+`, `-`, `@`, `\t`, `\r`).

## Approved Rules for Upcoming Modules
- **Task timer rule:** Strictly **one non-ended (`running` or `paused`) task timer per employee**. Switching tasks atomically stops the existing timer and starts the new one while preserving historical sessions and events.
- **Paused time** never counts toward active working duration on a task.
