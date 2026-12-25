# Project Specification (`PROJECT_SPEC.md`)

## Overview
EATTS is an internal **Employee Attendance and Task Time Tracking System** for a hybrid (office and remote) team. It is a focused internal operations tool, not a full HRMS.

## Objectives
- Reliable server-timestamped employee attendance (office and remote modes).
- Break tracking with overlap prevention.
- Project and task management with assignment history.
- Server-authoritative task time tracking (one non-ended timer per employee).
- Daily work reporting linked to tracked task time.
- Attendance correction requests and approval workflows without overwriting history.
- Employee and project reporting in `Asia/Kolkata`.
- Strict role-based authorization and auditable event history.

## Non-Goals
- Payroll, leave balance accounting, recruitment, or benefits management.
- Covert employee surveillance (no screenshots, keylogging, webcam, or hidden tracking).

## Approved Stack & Version Targets
- **Backend:** Laravel 13 (`13.49.0`)
- **PHP:** Production target `8.4` (local dev `8.5.12`)
- **Database:** MySQL production target `8.4` InnoDB (local dev `9.6.0`; avoid MySQL 9-only SQL)
- **Frontend:** React 19 + TypeScript + Inertia.js v3 + Tailwind CSS v4 + `lucide-react`
- **Auth:** Laravel Fortify (session auth, public registration disabled; Sanctum deferred)
- **RBAC:** Spatie Laravel Permission v8 (`admin`, `manager`, `employee`)
- **Cache / Queue:** `database` during local development; Redis deferred to Docker/deployment
- **Testing:** PHPUnit 12 (`sqlite :memory:` + MySQL `eatts_test`)
- **Deployment:** Docker + Nginx + VPS (later phase)
