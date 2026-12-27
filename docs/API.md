# Routes & API Reference (`API.md`)

The application uses **Inertia.js session-authenticated web routes** (`routes/web.php`). Sanctum JSON API routes (`routes/api.php`) are intentionally deferred until an external/mobile client is required.

## Authentication Routes (Laravel Fortify)
Public registration (`/register`) is **disabled** (`404`).

| Method | URI | Purpose |
|---|---|---|
| GET / POST | `/login` | Sign in (rate-limited: 5/min per email+IP; blocks inactive accounts) |
| POST | `/logout` | Sign out (audited) |
| GET / POST | `/forgot-password` | Request password reset link |
| GET | `/reset-password/{token}` | Reset password form (Inertia) |
| POST | `/reset-password` | Complete password reset (audited) |
| PUT | `/user/password` | Authenticated user password update |

## Application Routes (`auth`, `active` middleware)

| Method | URI | Name | Authorization |
|---|---|---|---|
| GET | `/` | `home` | Redirects to `/dashboard` (auth) or `/login` (guest) |
| GET | `/dashboard` | `dashboard` | Authenticated active user (role-scoped payload) |
| GET | `/employees` | `employees.index` | `EmployeePolicy::viewAny` (Admin all, Manager team) |
| GET | `/employees/create` | `employees.create` | `EmployeePolicy::create` (Admin) |
| POST | `/employees` | `employees.store` | `StoreEmployeeRequest` + Admin |
| GET | `/employees/{employee}` | `employees.show` | `EmployeePolicy::view` (Admin any, Manager self/team, Employee self) |
| GET | `/employees/{employee}/edit` | `employees.edit` | `EmployeePolicy::update` (Admin) |
| PUT/PATCH | `/employees/{employee}` | `employees.update` | `UpdateEmployeeRequest` + Admin |
| POST | `/employees/{employee}/deactivate` | `employees.deactivate` | `EmployeePolicy::deactivate` (Admin, not self, active only) |
| GET | `/attendance` | `attendance.index` | `AttendanceSessionPolicy::viewOwn` |
| POST | `/attendance/clock-in` | `attendance.clock-in` | `ClockInRequest` (`trackOwn`; server timestamp) |
| POST | `/attendance/clock-out` | `attendance.clock-out` | `AttendanceSessionPolicy::trackOwn` (blocks if break active) |
| POST | `/attendance/breaks/start` | `attendance.breaks.start` | `StartBreakRequest` (`trackOwn`) |
| POST | `/attendance/breaks/end` | `attendance.breaks.end` | `AttendanceSessionPolicy::trackOwn` |
| GET | `/attendance/team` | `attendance.team` | `AttendanceSessionPolicy::viewTeam` (Admin all, Manager team) |
| GET | `/attendance/corrections` | `attendance.corrections.index` | `AttendanceCorrectionRequestPolicy::viewQueue` |
| POST | `/attendance/{attendanceSession}/corrections` | `attendance.corrections.store` | `StoreCorrectionRequest` (own completed session) |
| POST | `/attendance/corrections/{correction}/decide` | `attendance.corrections.decide` | `DecideCorrectionRequest` (Admin/Manager, not self) |
| GET | `/attendance/{attendanceSession}` | `attendance.show` | `AttendanceSessionPolicy::view` |
| GET / POST | `/projects`, `/projects/create`, `/projects/{project}`, `/projects/{project}/edit`, `PUT /projects/{project}` | `projects.*` | `ProjectPolicy` (Admin all, Manager assigned/created, Employee member view) |
| POST | `/projects/{project}/archive` | `projects.archive` | `ProjectPolicy::archive` |
| POST / DELETE | `/projects/{project}/members`, `/projects/{project}/members/{member}` | `projects.members.*` | `ProjectPolicy::manageMembers` (soft removal; Option A blocks open tasks) |
| GET / POST | `/projects/{project}/tasks/create`, `/projects/{project}/tasks` | `projects.tasks.*` | `TaskPolicy::createIn` (members-only assignees) |
| GET | `/tasks`, `/tasks/{task}` | `tasks.index`, `tasks.show` | `TaskPolicy` (scoped server-side) |
| GET / PUT | `/tasks/{task}/edit`, `/tasks/{task}` | `tasks.edit`, `tasks.update` | `TaskPolicy::update` (Admin/Manager) |
| POST | `/tasks/{task}/assignments` | `tasks.assignments.store` | `TaskPolicy::assign` (Admin/Manager; members only) |
| POST | `/tasks/{task}/status` | `tasks.status.store` | `TaskPolicy::updateStatus` (blocks employee cancel/reopen; note required for `blocked`) |
| POST | `/tasks/{task}/comments` | `tasks.comments.store` | `TaskPolicy::comment` |
| GET | `/time-tracking` | `time-tracking.index` | `TaskTimeSessionPolicy::viewOwn` |
| GET | `/time-tracking/history` | `time-tracking.history` | `TaskTimeSessionPolicy::viewHistory` (Admin all, Manager assigned/created projects + self) |
| POST | `/time-tracking/start` | `time-tracking.start` | `StartTaskTimerRequest` (`trackOwn`; server UTC timestamp) |
| POST | `/time-tracking/pause` | `time-tracking.pause` | `TaskTimeSessionPolicy::trackOwn` |
| POST | `/time-tracking/resume` | `time-tracking.resume` | `TaskTimeSessionPolicy::trackOwn` |
| POST | `/time-tracking/stop` | `time-tracking.stop` | `TaskTimeSessionPolicy::trackOwn` |
| POST | `/time-tracking/switch` | `time-tracking.switch` | `SwitchTaskTimerRequest` (atomic transaction) |
| GET / POST / PUT | `/daily-reports`, `/daily-reports/create`, `/daily-reports/{dailyReport}`, `/daily-reports/{dailyReport}/edit` | `daily-reports.*` | `DailyWorkReportPolicy` (draft/changes_requested editable) |
| POST | `/daily-reports/{dailyReport}/submit` | `daily-reports.submit` | Owner only; creates new pending `Approval` row |
| GET | `/daily-reports/reviews` | `daily-reports.reviews.index` | Admin all, Manager direct reports |
| POST | `/daily-reports/{dailyReport}/review` | `daily-reports.review` | `ReviewDailyReportRequest` (not self; comment required for `changes_requested`) |
| GET | `/reports/{attendance,time-tracking,projects,reconciliation}` | `reports.*` | Admin/Manager scoped |
| GET | `/reports/{attendance,time-tracking,projects,reconciliation}/export` | `reports.*.export` | Streamed CSV with formula-injection sanitization |
| GET | `/audit-logs` | `audit-logs.index` | `AuditLogPolicy::viewAny` (Admin; user/event/module/IST date filters) |
