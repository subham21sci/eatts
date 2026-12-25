# Architecture (`ARCHITECTURE.md`)

## Style: Modular Monolith (Standard Laravel Structure)
Business modules are separated by namespace inside Laravel's standard directories rather than custom top-level `Modules/` folders.

```text
app/
├── Actions/Employees/     # Transactional write operations (Create, Update, Deactivate)
├── Enums/                 # RoleName, PermissionName, WorkMode
├── Http/
│   ├── Controllers/       # Thin controllers grouped by module
│   ├── Middleware/        # HandleInertiaRequests, EnsureUserIsActive
│   └── Requests/          # Form Requests grouped by module
├── Models/                # User, Department, Employee, AuditLog
├── Policies/              # EmployeePolicy, DepartmentPolicy, AuditLogPolicy
├── Providers/             # AppServiceProvider, FortifyServiceProvider
└── Services/              # AuditLogger (append-only, secret-redacting)
```

Frontend mirrors modules under `resources/js/`: `components/`, `layouts/`, `lib/`, `pages/`, and `types/`.

## Key Architectural Decisions
- **Server-trusted UTC time:** `config/app.php` keeps `'timezone' => 'UTC'`; MySQL connection enforces `SET time_zone='+00:00'`; `config/app.php` exposes `'display_timezone' => 'Asia/Kolkata'` for UI/report display.
- **Append-only audit & future time events:** Model-level guards prevent updates/deletes on `AuditLog`; future `attendance_events` and `task_time_events` will follow the same pattern.
- **Transactional writes:** Employee creation, updates, role changes, and deactivation run inside `DB::transaction()`. Deactivation locks the `Employee` row with `lockForUpdate()` and deletes database sessions for that user.
- **Inertia-first:** Web session authentication with CSRF protection; Sanctum deferred until a token API is needed.
