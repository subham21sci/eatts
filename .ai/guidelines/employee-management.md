# Employee Management System — AI Development Guidelines

## 1. Project Overview

Build a secure, responsive Employee Attendance and Task Time Tracking System.

The application will be used by a hybrid team (office and remote employees).

The main objectives are:
- Reliable employee attendance.
- Office and remote work tracking.
- Project and task management.
- Task-wise time tracking.
- Daily work reporting.
- Attendance and timesheet approvals.
- Employee and project performance reports.
- Protection against unauthorized data manipulation.

This is an internal business application, not a complete HRMS.

## 2. Technology Stack

Always follow this technology stack:

- Backend: Laravel 13
- Language: PHP 8.4
- Frontend: React + TypeScript
- Integration: Inertia.js
- UI: Tailwind CSS
- Database: MySQL 8.4
- Authentication: Laravel Sanctum (where API authentication is needed; use the starter kit's existing authentication approach)
- Authorization: Spatie Laravel Permission
- Cache and Queue: Redis
- Testing: Pest / PHPUnit
- Deployment: Docker + Nginx + VPS

Do not switch to Node.js, Express, PostgreSQL or another backend/database technology.

## 3. Architecture

Use a Modular Monolith architecture.

Keep business modules logically separated.

Suggested modules:

1. Authentication
2. Employee Management
3. Work Schedules
4. Attendance
5. Break Management
6. Projects
7. Task Management
8. Time Tracking
9. Daily Work Reports
10. Approvals
11. Audit Logs
12. Reporting

Do not introduce microservices.

Do not create unnecessary abstractions.

Follow existing Laravel conventions and repository structure.

## 4. Coding Standards

- Follow Laravel best practices.
- Use PSR-12 formatting.
- Use meaningful class, method and variable names.
- Keep controllers thin.
- Use Form Requests for validation.
- Use Laravel Policies for authorization.
- Use Services or Actions for complex business logic.
- Use Eloquent relationships correctly.
- Avoid unnecessary database queries.
- Avoid N+1 queries.
- Use database transactions for critical operations.
- Keep reusable frontend components organized.
- Use TypeScript types instead of unnecessary `any`.
- Keep frontend and backend responsibilities clearly separated.

## 5. Database Guidelines

MySQL 8.4 is the only primary database.

- Use InnoDB.
- Define foreign keys appropriately.
- Add indexes for frequently queried columns.
- Store authoritative timestamps in UTC.
- Use DATETIME(6) where precision is required.
- Display dates in Asia/Kolkata timezone.
- Avoid unnecessary duplicated data.
- Never delete historical attendance or task-time records.
- Deactivate employees instead of deleting historical employee data.
- Use database constraints and transactions to protect important records.

Do not modify existing migrations or production data destructively.

## 6. Attendance Rules

Employees must be able to:

- Clock in.
- Clock out.
- Start breaks.
- End breaks.
- Select office or remote work mode.
- View attendance history.
- Request attendance corrections.

Important rules:

- Generate official timestamps on the server.
- Never trust browser timestamps.
- Prevent duplicate clock-ins.
- Prevent clock-out without an active attendance session.
- Prevent overlapping breaks.
- Preserve original attendance events.
- Do not allow employees to directly edit or delete historical records.
- Use correction requests and manager approval for changes.

## 7. Task Time Tracking Rules

Employees must be able to:

- View assigned tasks.
- Start task timers.
- Pause timers.
- Resume timers.
- Stop or switch tasks.
- Complete tasks.
- Submit work descriptions.

Important rules:

- Only one active task timer per employee.
- Use server-generated timestamps.
- Calculate task duration on the backend.
- Paused time must not count as working time on that task.
- Prevent duplicate timer sessions.
- Use database transactions and concurrency controls.
- Preserve original task-time events.
- Never rely on frontend timer calculations as authoritative data.

## 8. Security and Authorization

Use role-based permissions.

Initial roles:

### Admin
- Full application management.
- Employee management.
- Project and task management.
- Attendance reports.
- Approval management.
- Audit history.

### Manager
- Team management.
- Task assignment.
- Team reports.
- Correction approvals where authorized.

### Employee
- Own attendance.
- Own tasks.
- Own time tracking.
- Own work reports.
- Correction requests.

Always enforce authorization in the backend.

Do not depend only on frontend route or button visibility.

Prevent employees from accessing other employees' private records.

Never expose passwords, authentication tokens or secrets in API responses or logs.

Do not implement covert employee surveillance.

## 9. Audit and Data Integrity

Maintain an auditable record of important actions.

Track:

- Attendance events.
- Break events.
- Task timer events.
- Task assignment changes.
- Approval decisions.
- Attendance corrections.
- Administrative changes.

Preserve original records.

Corrections must create separate records and retain the original values.

An ordinary application user must not be able to modify or delete historical events.

Do not claim absolute immutability against database administrators; use restricted database access and protected backups.

## 10. Testing Requirements

Every important feature must have tests.

Use Pest or PHPUnit for backend testing.

Test:

- Authentication.
- Role permissions.
- Attendance state transitions.
- Duplicate clock-in prevention.
- Break calculations.
- Task timer calculations.
- Concurrent timer operations.
- Correction approval.
- Unauthorized access.
- Historical record protection.

Use frontend and end-to-end tests where appropriate.

Never claim tests passed unless they were actually executed.

## 11. AI Development Workflow

Follow this process for every feature:

1. Understand the requirement.
2. Inspect existing code.
3. Prepare an implementation plan.
4. Identify database changes.
5. Implement backend.
6. Implement frontend.
7. Add tests.
8. Run tests.
9. Review security and business logic.
10. Summarize changes.

Do not implement multiple unrelated modules simultaneously.

Do not modify unrelated files.

Do not introduce dependencies without explaining why.

Ask for approval before destructive changes, major architectural changes or important business-rule decisions.

## 12. Documentation

Maintain these project documents:

- PROJECT_SPEC.md
- PRD.md
- ARCHITECTURE.md
- DATABASE.md
- BUSINESS_RULES.md
- API.md
- SECURITY.md
- TESTING.md
- DEPLOYMENT.md

Update relevant documentation whenever implementation changes affect the architecture, schema or business rules.

## 13. Most Important Rules

1. Follow Laravel Boost's framework guidelines.
2. Follow this project guideline.
3. MySQL is the primary database.
4. Laravel is the backend.
5. React + TypeScript is the frontend.
6. Use modular monolith architecture.
7. Protect attendance and task-time records.
8. Use server-generated timestamps.
9. Test business rules and authorization.
10. Prioritize correctness, security and maintainability over speed.