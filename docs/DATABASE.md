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

## Weekend 2 Tables (Implemented)
- `attendance_sessions`: `id`, `employee_id` (FK `employees` `RESTRICT`), `work_date` (`DATE`, IST clock-in date), `work_mode`, `status` (`clocked_in`/`on_break`/`clocked_out`), `clocked_in_at` (`DATETIME(6)` UTC), `clocked_out_at` (`DATETIME(6)` UTC nullable), `total_break_seconds`, `net_work_seconds`, `active_flag` (`TINYINT UNSIGNED` nullable; `UNIQUE (employee_id, active_flag)`).
- `break_sessions`: `id`, `attendance_session_id` (FK `attendance_sessions` `RESTRICT`), `employee_id` (FK `employees` `RESTRICT`), `break_type`, `started_at` (`DATETIME(6)`), `ended_at` (`DATETIME(6)` nullable), `duration_seconds`, `active_flag` (`UNIQUE (attendance_session_id, active_flag)`).
- `attendance_correction_requests`: `id`, `attendance_session_id`, `employee_id`, `correction_type`, `original_*` snapshots, `requested_*` UTC values, `reason`, `status` (`pending`/`approved`/`rejected`).
- `attendance_events`: append-only (`created_at` only, no `updated_at`), `event_type`, `source` (`employee`/`system`/`correction`), `occurred_at` (`DATETIME(6)` UTC), `actor_user_id`, nullable `correction_request_id` (`RESTRICT`), `metadata` JSON.
- `approvals`: polymorphic approval ledger (`approvable_type`, `approvable_id`, `requested_by`, `decided_by`, `status`, `decision_note`, `decided_at` `DATETIME(6)`).

## Weekend 3 Tables (Implemented)
- `projects`: `id`, `code` (unique), `name`, `description`, `client_name`, `status` (`planned`/`active`/`on_hold`/`completed`/`archived`), `starts_on`, `due_on`, `created_by` (FK `users` `RESTRICT`), `archived_at` (`DATETIME(6)` nullable).
- `project_members`: `id`, `project_id`, `employee_id`, `project_role` (`lead`/`member`), `added_by`, `joined_at`, `removed_at`, `active_flag` (`UNIQUE (project_id, employee_id, active_flag)`).
- `tasks`: `id`, `project_id`, `title`, `description`, `priority`, `status`, `estimated_hours` (`DECIMAL(6,2)`), `due_date`, `created_by`, `completed_at`, `cancelled_at`.
- `task_assignments`: `id`, `task_id`, `employee_id`, `assigned_by`, `assigned_at`, `unassigned_at`, `active_flag` (`UNIQUE (task_id, employee_id, active_flag)`).
- `task_comments`: `id`, `task_id`, `author_user_id`, `comment_type` (`comment`/`progress_update`/`blocker`), `body`.
- `task_status_histories`: append-only (`created_at` only), `from_status`, `to_status`, `changed_by`, `note`, `changed_at` (`DATETIME(6)`).

## Weekend 4 Tables (Implemented)
- `task_time_sessions`: `id`, `employee_id` (FK `employees` `RESTRICT`), `task_id` (FK `tasks` `RESTRICT`), `work_date` (`DATE`, IST start date), `status` (`running`/`paused`/`stopped`), `started_at` (`DATETIME(6)` UTC), `ended_at` (`DATETIME(6)` UTC nullable), `accumulated_seconds`, `current_segment_started_at` (`DATETIME(6)` UTC nullable), `total_duration_seconds`, `active_flag` (`1` for `running` OR `paused`; `NULL` when `stopped`; `UNIQUE (employee_id, active_flag)`).
- `task_time_events`: append-only (`created_at` only), `event_type` (`started`/`paused`/`resumed`/`stopped`/`switched`), `occurred_at` (`DATETIME(6)` UTC), `actor_user_id`, `metadata` JSON.

## Weekend 5 Tables (Implemented)
- **Weekend 5 (daily_work_reports)** extended in **DWA-1 (no destructive changes):**
  - Additive columns: `source_mode` (`manual`/`auto`, default `'manual'`), `generated_snapshot` (`JSON`), `snapshot_hash` (`VARCHAR(64)`), `generated_at` (`DATETIME(6)`), `generation_version` (`INT UNSIGNED`), `has_incomplete_timer` (`BOOLEAN`), `has_pending_correction` (`BOOLEAN`), `employee_explanation` (`TEXT`), `correction_request_note` (`TEXT`), `manager_remarks` (`TEXT`), `review_started_at` (`DATETIME(6)`), `manager_review_started_at` (`DATETIME(6)`).
  - Existing manual reports stay `source_mode = 'manual'` and remain completely readable.
  - `UNIQUE (employee_id, work_date)` enforces strictly one report per employee per local `Asia/Kolkata` work date.
- `daily_work_report_tasks`: optional task links (`UNIQUE (daily_work_report_id, task_id)`).
- Reuses existing `approvals` table (`morphMany`, adding `changes_requested` to `ApprovalStatus` enum) and `audit_logs` table (no duplicate tables).

## RBAC-2 Extensions (Dynamic Roles & Permissions Foundation)
- `roles` extended additively with: `display_name` (`VARCHAR(120)` nullable), `description` (`TEXT` nullable), `is_active` (`BOOLEAN`, default `true`, indexed), `is_system` (`BOOLEAN`, default `false`, indexed).
- `permissions` extended additively with: `display_name` (`VARCHAR(120)` nullable), `description` (`TEXT` nullable), `module` (`VARCHAR(60)` nullable, indexed), `is_active` (`BOOLEAN`, default `true`, indexed), `is_system` (`BOOLEAN`, default `false`, indexed).
- Backfill marks predefined roles (`admin`, `manager`, `employee`) and all 42 existing permissions as `is_active = true`, `is_system = true`.
- Adds 11 system RBAC permissions (`roles.{view,create,edit,deactivate}`, `permissions.{view,create,edit,deactivate}`, `user_access.{view,manage}`, `access_history.view`) and the protected `super_admin` role (`guard_name = 'web'`, `is_active = true`, `is_system = true`).
- RBAC management permissions are assigned initially **only** to `super_admin`. No user receives `super_admin` automatically via migration or seeder; use `php artisan app:bootstrap-super-admin` once `superadmin@subhamsci.in` exists.
- The backfill migration's `down()` method is intentionally a no-op to prevent accidental deletion of `super_admin` or role assignments.
- **RBAC-3 (no new migrations):** Role lifecycle management reuses the extended `roles`, `permissions`, `role_has_permissions`, `model_has_roles`, and append-only `audit_logs` tables. Deactivating a role sets `roles.is_active = false` while preserving all pivot rows.
- **RBAC-4 (no new migrations):** Permission lifecycle management reuses the extended `permissions`, `roles`, `role_has_permissions`, `model_has_permissions`, and append-only `audit_logs` tables. Deactivating a permission sets `permissions.is_active = false` while preserving all pivot rows.
- **RBAC-5 (no new migrations):** User multi-role and additive direct permission assignment reuses `model_has_roles`, `model_has_permissions`, and `audit_logs`. Employee Edit no longer executes `syncRoles()`.

## Planned Tables (Future Phases)
- `work_schedules`, `employee_work_schedules`

*SQLite/MySQL compatibility note:* Enum-like columns use `VARCHAR` cast via PHP enums rather than MySQL-specific `ENUM` DDL.
