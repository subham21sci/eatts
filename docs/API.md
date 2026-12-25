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
| GET | `/audit-logs` | `audit-logs.index` | `AuditLogPolicy::viewAny` (Admin) |
