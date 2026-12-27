<?php

declare(strict_types=1);

namespace App\Http\Controllers\AccessControl;

use App\Actions\Rbac\CreatePermissionAction;
use App\Actions\Rbac\TogglePermissionStatusAction;
use App\Actions\Rbac\UpdatePermissionAction;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rbac\StorePermissionRequest;
use App\Http\Requests\Rbac\UpdatePermissionRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PermissionController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Permission::class);

        /** @var User $actor */
        $actor = $request->user();

        $search = trim((string) $request->string('search'));
        $module = trim((string) $request->string('module'));
        $status = (string) $request->string('status');

        $permissions = Permission::query()
            ->where('guard_name', 'web')
            ->withCount(['roles', 'users'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($builder) use ($search): void {
                    $builder->where('name', 'like', "%{$search}%")
                        ->orWhere('display_name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($module !== '', fn ($query) => $query->where('module', $module))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('module')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Permission $permission): array => [
                'id' => $permission->id,
                'name' => $permission->name,
                'display_name' => $permission->displayLabel(),
                'module' => $permission->moduleName(),
                'module_label' => Str::headline(str_replace('_', ' ', $permission->moduleName())),
                'description' => $permission->description,
                'guard_name' => $permission->guard_name,
                'roles_count' => $permission->roles_count,
                'direct_users_count' => $permission->users_count,
                'is_active' => $permission->isActive(),
                'is_system' => $permission->isProtectedSystemPermission(),
                'can_edit' => $actor->can('update', $permission),
            ]);

        $modules = Permission::query()
            ->where('guard_name', 'web')
            ->whereNotNull('module')
            ->distinct()
            ->orderBy('module')
            ->pluck('module')
            ->map(static fn (string $value): array => [
                'value' => $value,
                'label' => Str::headline(str_replace('_', ' ', $value)),
            ])
            ->values()
            ->all();

        return Inertia::render('AccessControl/Permissions/Index', [
            'permissions' => $permissions,
            'modules' => $modules,
            'filters' => [
                'search' => $search,
                'module' => $module,
                'status' => $status,
            ],
            'canCreate' => $actor->can('create', Permission::class),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Permission::class);

        $existingModules = Permission::query()
            ->where('guard_name', 'web')
            ->whereNotNull('module')
            ->distinct()
            ->orderBy('module')
            ->pluck('module')
            ->values()
            ->all();

        return Inertia::render('AccessControl/Permissions/Create', [
            'existingModules' => $existingModules,
        ]);
    }

    public function store(StorePermissionRequest $request, CreatePermissionAction $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $permission = $action->handle($request->validated(), $actor);
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('access-control.permissions.show', $permission)
            ->with('success', "Permission \"{$permission->displayLabel()}\" created successfully.");
    }

    public function show(Request $request, Permission $permission): Response
    {
        Gate::authorize('view', $permission);

        /** @var User $actor */
        $actor = $request->user();

        $roles = $permission->roles()
            ->withCount('users')
            ->orderByDesc('is_system')
            ->orderBy('display_name')
            ->get()
            ->map(static fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'display_name' => $role->displayLabel(),
                'is_active' => $role->isActive(),
                'is_system' => $role->isProtectedSystemRole(),
                'users_count' => $role->users_count,
            ])
            ->values()
            ->all();

        $directUsers = $permission->users()
            ->orderBy('users.name')
            ->limit(50)
            ->get(['users.id', 'users.name', 'users.email', 'users.is_active'])
            ->map(static fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => $user->is_active,
            ])
            ->values()
            ->all();

        $directUsersTotal = $permission->users()->count();

        $roleIds = array_column($roles, 'id');
        $inheritedUsers = [];
        $inheritedUsersTotal = 0;

        if ($roleIds !== []) {
            $inheritedQuery = User::query()
                ->whereHas('roles', fn ($query) => $query->whereIn('roles.id', $roleIds));

            $inheritedUsersTotal = (clone $inheritedQuery)->count();

            $inheritedUsers = $inheritedQuery
                ->with(['roles' => fn ($query) => $query->whereIn('roles.id', $roleIds)->orderBy('name')])
                ->orderBy('name')
                ->limit(50)
                ->get(['id', 'name', 'email', 'is_active'])
                ->map(static fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_active' => $user->is_active,
                    'via_roles' => $user->roles->map(static fn (Role $r): array => [
                        'name' => $r->name,
                        'display_name' => $r->displayLabel(),
                        'is_active' => $r->isActive(),
                    ])->values()->all(),
                ])
                ->values()
                ->all();
        }

        return Inertia::render('AccessControl/Permissions/Show', [
            'permission' => [
                'id' => $permission->id,
                'name' => $permission->name,
                'display_name' => $permission->displayLabel(),
                'module' => $permission->moduleName(),
                'module_label' => Str::headline(str_replace('_', ' ', $permission->moduleName())),
                'description' => $permission->description,
                'guard_name' => $permission->guard_name,
                'is_active' => $permission->isActive(),
                'is_system' => $permission->isProtectedSystemPermission(),
                'created_at' => $permission->created_at?->toIso8601String(),
                'updated_at' => $permission->updated_at?->toIso8601String(),
            ],
            'roles' => $roles,
            'directUsers' => $directUsers,
            'directUsersTotal' => $directUsersTotal,
            'inheritedUsers' => $inheritedUsers,
            'inheritedUsersTotal' => $inheritedUsersTotal,
            'canViewRoles' => $actor->can(PermissionName::RolesView->value),
            'actions' => [
                'canEdit' => $actor->can('update', $permission),
                'canDeactivate' => $actor->can('deactivate', $permission),
                'canActivate' => $actor->can('activate', $permission),
            ],
        ]);
    }

    public function edit(Permission $permission): Response
    {
        Gate::authorize('update', $permission);

        $existingModules = Permission::query()
            ->where('guard_name', 'web')
            ->whereNotNull('module')
            ->distinct()
            ->orderBy('module')
            ->pluck('module')
            ->values()
            ->all();

        return Inertia::render('AccessControl/Permissions/Edit', [
            'permission' => [
                'id' => $permission->id,
                'name' => $permission->name,
                'display_name' => $permission->displayLabel(),
                'module' => $permission->moduleName(),
                'description' => $permission->description ?? '',
                'guard_name' => $permission->guard_name,
                'is_active' => $permission->isActive(),
                'is_system' => $permission->isProtectedSystemPermission(),
            ],
            'existingModules' => $existingModules,
        ]);
    }

    public function update(
        UpdatePermissionRequest $request,
        Permission $permission,
        UpdatePermissionAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->handle($permission, $request->validated(), $actor);
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('access-control.permissions.show', $permission)
            ->with('success', "Permission \"{$permission->fresh()->displayLabel()}\" updated successfully.");
    }

    public function deactivate(
        Request $request,
        Permission $permission,
        TogglePermissionStatusAction $action,
    ): RedirectResponse {
        Gate::authorize('deactivate', $permission);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->deactivate($permission, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Permission \"{$permission->displayLabel()}\" has been deactivated. Existing assignments were preserved.");
    }

    public function activate(
        Request $request,
        Permission $permission,
        TogglePermissionStatusAction $action,
    ): RedirectResponse {
        Gate::authorize('activate', $permission);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->activate($permission, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Permission \"{$permission->displayLabel()}\" has been reactivated.");
    }
}
