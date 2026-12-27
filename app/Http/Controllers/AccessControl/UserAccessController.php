<?php

declare(strict_types=1);

namespace App\Http\Controllers\AccessControl;

use App\Actions\Rbac\SyncUserDirectPermissionsAction;
use App\Actions\Rbac\SyncUserRolesAction;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rbac\SyncUserDirectPermissionsRequest;
use App\Http\Requests\Rbac\SyncUserRolesRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Rbac\UserEffectiveAccessService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class UserAccessController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAccessAny', User::class);

        $search = trim((string) $request->string('search'));
        $roleFilter = trim((string) $request->string('role'));
        $status = (string) $request->string('status');

        $users = User::query()
            ->with([
                'roles:id,name,display_name,is_active,is_system',
                'roles.permissions:id,name,is_active',
                'permissions:id,name,is_active',
                'employee:id,user_id,employee_code',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($builder) use ($search): void {
                    $builder->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhereHas('employee', fn ($emp) => $emp->where('employee_code', 'like', "%{$search}%"));
                });
            })
            ->when($roleFilter !== '', function ($query) use ($roleFilter): void {
                $query->whereHas('roles', fn ($roleQuery) => $roleQuery->where('roles.name', $roleFilter));
            })
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'employee_code' => $user->employee?->employee_code,
                'is_active' => $user->is_active,
                'roles' => $user->roles->map(static fn (Role $role): array => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'display_name' => $role->displayLabel(),
                    'is_active' => $role->isActive(),
                    'is_super_admin' => $role->isSuperAdmin(),
                ])->values()->all(),
                'direct_permissions_count' => $user->permissions->count(),
                'effective_permissions_count' => $user->getAllPermissions()->count(),
            ]);

        $roleOptions = Role::query()
            ->where('guard_name', 'web')
            ->orderByDesc('is_system')
            ->orderBy('display_name')
            ->get(['name', 'display_name'])
            ->map(static fn (Role $role): array => [
                'value' => $role->name,
                'label' => $role->displayLabel(),
            ])
            ->values()
            ->all();

        return Inertia::render('AccessControl/UserAccess/Index', [
            'users' => $users,
            'roleOptions' => $roleOptions,
            'filters' => [
                'search' => $search,
                'role' => $roleFilter,
                'status' => $status,
            ],
        ]);
    }

    public function show(
        Request $request,
        User $user,
        UserEffectiveAccessService $accessService,
    ): Response {
        Gate::authorize('viewAccess', $user);

        /** @var User $actor */
        $actor = $request->user();

        $user->loadMissing([
            'roles:id,name,display_name,description,is_active,is_system',
            'roles.permissions:id,name,display_name,description,module,is_active,is_system',
            'permissions:id,name,display_name,description,module,is_active,is_system',
            'employee:id,user_id,employee_code,job_title,is_active',
        ]);

        $actorIsSuperAdmin = $actor->isSuperAdmin();
        $rbacProtectedNames = PermissionName::rbacManagementValues();

        $assignedRoleIds = $user->roles->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $directPermissionIds = $user->permissions->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $allRoles = Role::query()
            ->where('guard_name', 'web')
            ->with('permissions:id,name,is_active')
            ->withCount('permissions')
            ->orderByDesc('is_system')
            ->orderBy('display_name')
            ->get()
            ->map(function (Role $role) use ($assignedRoleIds, $actor, $actorIsSuperAdmin, $rbacProtectedNames): array {
                $isAssigned = in_array($role->id, $assignedRoleIds, true);
                $canAssignByDelegation = $actorIsSuperAdmin || (! $role->isSuperAdmin() && $role->permissions
                    ->filter(static fn (Permission $p): bool => $p->isActive())
                    ->every(static fn (Permission $p): bool => ! in_array($p->name, $rbacProtectedNames, true)
                        && $actor->hasPermissionTo($p->name, 'web')));

                $canRemove = ! $role->isSuperAdmin() || $actorIsSuperAdmin;

                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'display_name' => $role->displayLabel(),
                    'description' => $role->description,
                    'permissions_count' => $role->permissions_count,
                    'is_active' => $role->isActive(),
                    'is_system' => $role->isProtectedSystemRole(),
                    'is_super_admin' => $role->isSuperAdmin(),
                    'is_assigned' => $isAssigned,
                    'can_assign' => $role->isActive() && $canAssignByDelegation,
                    'can_remove' => $canRemove,
                ];
            })
            ->values()
            ->all();

        $allPermissions = Permission::query()
            ->where('guard_name', 'web')
            ->orderBy('module')
            ->orderBy('name')
            ->get();

        $inheritedIds = $user->getPermissionsViaRoles()
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $directPermissionModules = $allPermissions
            ->groupBy(fn (Permission $permission): string => $permission->moduleName())
            ->sortKeys()
            ->map(function ($permissions, string $module) use ($directPermissionIds, $inheritedIds, $actor, $actorIsSuperAdmin, $rbacProtectedNames): array {
                return [
                    'module' => $module,
                    'label' => Str::headline(str_replace('_', ' ', $module)),
                    'permissions' => $permissions->map(function (Permission $permission) use ($directPermissionIds, $inheritedIds, $actor, $actorIsSuperAdmin, $rbacProtectedNames): array {
                        $isDirect = in_array($permission->id, $directPermissionIds, true);
                        $isInherited = in_array($permission->id, $inheritedIds, true);
                        $canAssign = $permission->isActive() && (
                            $actorIsSuperAdmin
                            || (! in_array($permission->name, $rbacProtectedNames, true) && $actor->hasPermissionTo($permission->name, 'web'))
                        );

                        return [
                            'id' => $permission->id,
                            'name' => $permission->name,
                            'display_name' => $permission->displayLabel(),
                            'description' => $permission->description,
                            'is_active' => $permission->isActive(),
                            'is_system' => $permission->isProtectedSystemPermission(),
                            'is_assigned' => $isDirect,
                            'is_inherited' => $isInherited,
                            'can_assign' => $canAssign,
                            'can_remove' => true,
                        ];
                    })->values()->all(),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('AccessControl/UserAccess/Show', [
            'targetUser' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => $user->is_active,
                'employee' => $user->employee !== null ? [
                    'id' => $user->employee->id,
                    'employee_code' => $user->employee->employee_code,
                    'job_title' => $user->employee->job_title,
                    'is_active' => $user->employee->is_active,
                ] : null,
            ],
            'assignedRoleIds' => $assignedRoleIds,
            'allRoles' => $allRoles,
            'directPermissionIds' => $directPermissionIds,
            'directPermissionModules' => $directPermissionModules,
            'effectivePermissions' => $accessService->effectivePermissionsWithSources($user),
            'accessHistory' => $accessService->accessHistoryFor($user),
            'canManage' => $actor->can('manageAccess', $user),
        ]);
    }

    public function syncRoles(
        SyncUserRolesRequest $request,
        User $user,
        SyncUserRolesAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        /** @var list<int> $roleIds */
        $roleIds = $request->validated('role_ids', []);

        try {
            $action->handle($user, $roleIds, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Roles updated for {$user->name}.");
    }

    public function syncDirectPermissions(
        SyncUserDirectPermissionsRequest $request,
        User $user,
        SyncUserDirectPermissionsAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        /** @var list<int> $permissionIds */
        $permissionIds = $request->validated('permission_ids', []);

        try {
            $action->handle($user, $permissionIds, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Direct permissions updated for {$user->name}.");
    }
}
