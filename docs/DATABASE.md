# Database Design (`DATABASE.md`)

## Engine & Timezone Rules
- Storage engine: **InnoDB** (`utf8mb4` / `utf8mb4_0900_ai_ci` on MySQL 8.4/9.x).
- Session timezone: **`+00:00` (UTC)** enforced via `config/database.php`.
- Precision: `DATETIME(6)` for authoritative event and deactivation timestamps.
- Display timezone: `Asia/Kolkata` (`APP_DISPLAY_TIMEZONE`).
- Historical safety: `ON DELETE RESTRICT` on foreign keys referencing `users`, `departments`, and `employees`. Employees are deactivated, never deleted.
- Protection rule: Never run `migrate:fresh` against the `eatts` database.

## Weekend 1 Tables (Implemented)
- `users`: base Laravel table extended with `is_active` (bool, indexed) and `deactivated_at` (`DATETIME(6)` nullable).
- `departments`: `id`, `name` (unique), `code` (unique), `is_active` (indexed), `timestamps(6)`.
- `employees`: `id`, `user_id` (unique FK `users` RESTRICT), `department_id` (nullable FK `departments` RESTRICT), `manager_id` (nullable self FK `employees` RESTRICT), `employee_code` (unique), `job_title`, `default_work_mode` (`office`/`remote`), `joined_on` (date), `is_active` (indexed), `deactivated_at` (`DATETIME(6)`), `timestamps(6)`. Composite indexes: `(manager_id, is_active)`, `(department_id, is_active)`.
- `audit_logs`: `id`, `actor_user_id` (nullable FK `users` RESTRICT), `event` (indexed), `auditable_type`, `auditable_id`, `old_values` (JSON), `new_values` (JSON), `ip_address`, `user_agent`, `created_at` (`DATETIME(6)`, indexed). Composite indexes: `(auditable_type, auditable_id)`, `(actor_user_id, created_at)`.
- Spatie Permission tables: `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`.

## Planned Tables (Future Phases)
- `work_schedules`, `employee_work_schedules`
- `attendance_sessions`, `attendance_events`, `break_sessions`, `attendance_correction_requests`
- `projects`, `project_members`, `tasks`, `task_assignments`
- `task_timer_sessions`, `task_time_events`
- `daily_work_reports`, `daily_work_report_items`, `approvals`

*SQLite/MySQL compatibility note:* Enum-like columns use `VARCHAR` cast via PHP enums rather than MySQL-specific `ENUM` DDL.
