# Product Requirements Document (`PRD.md`)

## Personas
- **Admin:** Full management of employees, departments, schedules, projects, tasks, approvals, reports, and read-only audit logs.
- **Manager:** Views own team, assigns tasks, reviews team reports, and approves authorized correction requests.
- **Employee:** Manages own attendance/breaks, assigned tasks, active timer, daily work reports, and correction requests.

## Current Phase Status — Weekend 1 (Implemented)
- Session login, logout, forgot/reset password via Laravel Fortify (registration disabled).
- Role-based access control (`admin`, `manager`, `employee`) with granular permissions.
- Employee directory (Admin: all; Manager: self + direct reports; Employee: self profile only).
- Admin-only employee creation, editing, role assignment, and deactivation (no hard deletes).
- Active-account enforcement middleware (`EnsureUserIsActive`) terminating deactivated sessions.
- Read-only, filterable Admin audit log viewer.
- Responsive Inertia/React/TypeScript application shell with live `Asia/Kolkata` clock display.

## Current Phase Status — Weekend 2 (Implemented)
- Attendance clock-in/clock-out (`office`/`remote`) with server-generated UTC timestamps & IST `work_date`.
- Break management (start/end with type, active break status, single active break constraint, strict Option B clock-out block during active break).
- Date-filtered personal attendance history & session detail view (break history, immutable event timeline, correction history).
- Admin/Manager team attendance view with employee, date range, and status filters.
- Attendance correction requests (employee reason required, IST→UTC conversion) & Manager/Admin approval/rejection preserving original events (Option A).

## Current Phase Status — Weekend 3 (Implemented)
- Projects CRUD, status lifecycle (`planned`/`active`/`on_hold`/`completed`/`archived`), archiving (no delete), and history-preserving membership management (Option A blocks removing members with open tasks).
- Strict Manager scoping (assigned/created projects only; Admins full power).
- Tasks CRUD under projects, priority/due date/`estimated_hours`, member-validated multi-employee assignment & reassignment history.
- Employee Task Dashboard (`/tasks`) with status/priority/due-date/project filters, status workflow (note required for blockers; cancel/reopen restricted to Admin/Manager), comments/updates/blockers, and immutable status history timeline.

## Current Phase Status — Weekend 4 (Implemented)
- Server-authoritative task time tracker (`/time-tracking`): start, pause, resume, stop, and atomic switch between assigned `todo`/`in_progress` tasks in non-archived projects.
- Strictly one non-ended (`running` or `paused`) timer per employee with DB unique constraint and row locking; full refresh/logout state recovery; daily IST tracked total & recent sessions.
- Admin/Manager time history (`/time-tracking/history`) filterable by employee, project, task, and date range with task-level finalized totals (scoped strictly to authorized projects for Managers).

## Current Phase Status — Weekend 5 (Implemented)
- Daily Work Reports (`/daily-reports`) with draft/submit/changes_requested/resubmit/approve workflow reusing polymorphic `approvals` table, optional task links, and tracked time summary.
- Manager/Admin Daily Report Review Queue (`/daily-reports/reviews`).
- Attendance Reports (daily/weekly/monthly summaries, department/employee/date filters), Task Time Reports (employee, task est. vs actual, daily/weekly), Project Reports, and Untracked Time Reconciliation (`/reports/*`) with formula-safe CSV exports.
- Enhanced Admin-only Audit History Viewer (`/audit-logs`) with user, action, module, and IST date-range filters plus before/after diffs.

## Upcoming Phases
- **M6:** Work Schedules & Production Deployment (Docker + Nginx + MySQL 8.4 + Redis).
- **M5:** Task Time Tracking (single non-ended timer per employee).
- **M6:** Daily Work Reports & Correction/Approval Workflow.
- **M7:** Reporting & Analytics (IST-aligned, CSV export).
- **M8:** Docker, Nginx, MySQL 8.4, Redis, and E2E testing.
