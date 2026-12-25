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

## Upcoming Phases
- **M2:** Department CRUD & Work Schedules.
- **M3:** Attendance (clock in/out, office/remote) & Break Management.
- **M4:** Projects & Task Management.
- **M5:** Task Time Tracking (single non-ended timer per employee).
- **M6:** Daily Work Reports & Correction/Approval Workflow.
- **M7:** Reporting & Analytics (IST-aligned, CSV export).
- **M8:** Docker, Nginx, MySQL 8.4, Redis, and E2E testing.
