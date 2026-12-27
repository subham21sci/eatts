<?php

declare(strict_types=1);

namespace App\Http\Controllers\AccessControl;

use App\Actions\Rbac\CreateRoleAction;
use App\Actions\Rbac\SyncRolePermissionsAction;
use App\Actions\Rbac\ToggleRoleStatusAction;
use App\Actions\Rbac\UpdateRoleAction;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rbac\StoreRoleRequest;
use App\Http\Requests\Rbac\SyncRolePermissionsRequest;
use App\Http\Requests\Rbac\UpdateRoleRequest;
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

class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Role::class);

        /** @var User $actor */
        $actor = $request->user();

        $search = trim((string) $request->string('search'));
        $status = (string) $request->string('status');

        $roles = Role::query()
            ->where('guard_name', 'web')
            ->withCount(['permissions', 'users'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($builder) use ($search): void {
                    $builder->where('name', 'like', "%{$search}%")
                        ->orWhere('display_name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderByDesc('is_system')
            ->orderBy('display_name')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'display_name' => $role->displayLabel(),
                'description' => $role->description,
                'guard_name' => $role->guard_name,
                'permissions_count' => $role->permissions_count,
                'users_count' => $role->users_count,
                'is_active' => $role->isActive(),
                'is_system' => $role->isProtectedSystemRole(),
                'is_super_admin' => $role->isSuperAdmin(),
                'created_at' => $role->created_at?->toIso8601String(),
                'can_edit' => $actor->can('update', $role),
                'can_deactivate' => $actor->can('deactivate', $role),
                'can_activate' => $actor->can('activate', $role),
            ]);

        return Inertia::render('AccessControl/Roles/Index', [
            'roles' => $roles,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
            'canCreate' => $actor->can('create', Role::class),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Role::class);

        return Inertia::render('AccessControl/Roles/Create');
    }

    public function store(StoreRoleRequest $request, CreateRoleAction $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $role = $action->handle($request->validated(), $actor);
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('access-control.roles.show', $role)
            ->with('success', "Role \"{$role->displayLabel()}\" created successfully.");
    }

    public function show(Request $request, Role $role): Response
    {
        Gate::authorize('view', $role);

        /** @var User $actor */
        $actor = $request->user();

        $role->load(['permissions:id,name,module,display_name,description,is_active,is_system']);
        $role->loadCount(['permissions', 'users']);

        $assignedPermissionIds = $role->permissions
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $assignedUsers = $role->users()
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

        $actorIsSuperAdmin = $actor->isSuperAdmin();
        $rbacProtectedNames = PermissionName::rbacManagementValues();

        $allPermissions = Permission::query()
            ->where('guard_name', 'web')
            ->orderBy('module')
            ->orderBy('name')
            ->get();

        $permissionModules = $allPermissions
            ->groupBy(fn (Permission $permission): string => $permission->moduleName())
            ->sortKeys()
            ->map(function ($permissions, string $module) use ($assignedPermissionIds, $role, $actor, $actorIsSuperAdmin, $rbacProtectedNames): array {
                return [
                    'module' => $module,
                    'label' => Str::headline(str_replace('_', ' ', $module)),
                    'permissions' => $permissions->map(function (Permission $permission) use ($assignedPermissionIds, $role, $actor, $actorIsSuperAdmin, $rbacProtectedNames): array {
                        $isAssigned = in_array($permission->id, $assignedPermissionIds, true);
                        $isProtectedFromRemoval = $role->isSuperAdmin() && $isAssigned;
                        $isAssignableByActor = $actorIsSuperAdmin
                            || (! in_array($permission->name, $rbacProtectedNames, true) && $actor->hasPermissionTo($permission->name, 'web'));

                        return [
                            'id' => $permission->id,
                            'name' => $permission->name,
                            'display_name' => $permission->displayLabel(),
                            'description' => $permission->description,
                            'is_active' => $permission->isActive(),
                            'is_system' => $permission->isProtectedSystemPermission(),
                            'is_assigned' => $isAssigned,
                            'can_assign' => $permission->isActive() && $isAssignableByActor,
                            'can_remove' => ! $isProtectedFromRemoval,
                        ];
                    })->values()->all(),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('AccessControl/Roles/Show', [
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'display_name' => $role->displayLabel(),
                'description' => $role->description,
                'guard_name' => $role->guard_name,
                'permissions_count' => $role->permissions_count,
                'users_count' => $role->users_count,
                'is_active' => $role->isActive(),
                'is_system' => $role->isProtectedSystemRole(),
                'is_super_admin' => $role->isSuperAdmin(),
                'created_at' => $role->created_at?->toIso8601String(),
                'updated_at' => $role->updated_at?->toIso8601String(),
            ],
            'assignedPermissionIds' => $assignedPermissionIds,
            'permissionModules' => $permissionModules,
            'assignedUsers' => $assignedUsers,
            'permissions' => [
                'canEdit' => $actor->can('update', $role),
                'canSyncPermissions' => $actor->can('syncPermissions', $role),
                'canDeactivate' => $actor->can('deactivate', $role),
                'canActivate' => $actor->can('activate', $role),
            ],
        ]);
    }

    public function edit(Role $role): Response
    {
        Gate::authorize('update', $role);

        return Inertia::render('AccessControl/Roles/Edit', [
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'display_name' => $role->displayLabel(),
                'description' => $role->description ?? '',
                'guard_name' => $role->guard_name,
                'is_active' => $role->isActive(),
                'is_system' => $role->isProtectedSystemRole(),
                'is_super_admin' => $role->isSuperAdmin(),
            ],
        ]);
    }

    public function update(
        UpdateRoleRequest $request,
        Role $role,
        UpdateRoleAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->handle($role, $request->validated(), $actor);
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('access-control.roles.show', $role)
            ->with('success', "Role \"{$role->fresh()->displayLabel()}\" updated successfully.");
    }

    public function syncPermissions(
        SyncRolePermissionsRequest $request,
        Role $role,
        SyncRolePermissionsAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        /** @var list<int> $permissionIds */
        $permissionIds = $request->validated('permission_ids', []);

        try {
            $action->handle($role, $permissionIds, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Permissions updated for role \"{$role->displayLabel()}\".");
    }

    public function deactivate(
        Request $request,
        Role $role,
        ToggleRoleStatusAction $action,
    ): RedirectResponse {
        Gate::authorize('deactivate', $role);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->deactivate($role, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Role \"{$role->displayLabel()}\" has been deactivated. Existing user assignments were preserved.");
    }

    public function activate(
        Request $request,
        Role $role,
        ToggleRoleStatusAction $action,
    ): RedirectResponse {
        Gate::authorize('activate', $role);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->activate($role, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Role \"{$role->displayLabel()}\" has been reactivated.");
    }
}
