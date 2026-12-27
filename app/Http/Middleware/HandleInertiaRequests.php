<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * @var string
     */
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'app' => [
                'name' => config('app.name'),
                'displayTimezone' => config('app.display_timezone', 'Asia/Kolkata'),
            ],
            'auth' => [
                'user' => function () use ($request): ?array {
                    $user = $request->user();

                    if (! $user instanceof User) {
                        return null;
                    }

                    $user->loadMissing([
                        'employee:id,user_id,employee_code,job_title,is_active',
                        'permissions:id,name,is_active',
                    ]);

                    if (! $user->relationLoaded('roles') || $user->roles->contains(fn ($role): bool => ! array_key_exists('is_active', $role->getAttributes()) || ! array_key_exists('display_name', $role->getAttributes()))) {
                        $user->load(['roles:id,name,display_name,is_active', 'roles.permissions:id,name,is_active']);
                    } else {
                        $user->loadMissing('roles.permissions:id,name,is_active');
                    }

                    $activeRoles = $user->getActiveRoles();
                    $isSuperAdmin = $user->is_active && $user->isSuperAdmin();

                    $effectivePermissionNames = $isSuperAdmin
                        ? Permission::query()->active()->where('guard_name', 'web')->orderBy('name')->pluck('name')->values()->all()
                        : $user->getAllPermissions()->pluck('name')->values()->all();

                    return [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'is_active' => $user->is_active,
                        'isSuperAdmin' => $isSuperAdmin,
                        'roles' => $activeRoles->pluck('name')->values()->all(),
                        'roleLabels' => $activeRoles->map(static fn (Role $role): string => $role->displayLabel())->values()->all(),
                        'permissions' => $effectivePermissionNames,
                        'employee' => $user->employee !== null ? [
                            'id' => $user->employee->id,
                            'employee_code' => $user->employee->employee_code,
                            'job_title' => $user->employee->job_title,
                            'is_active' => $user->employee->is_active,
                        ] : null,
                    ];
                },
            ],
            'flash' => [
                'success' => fn (): ?string => $request->session()->get('success'),
                'error' => fn (): ?string => $request->session()->get('error'),
                'status' => fn (): ?string => $request->session()->get('status'),
            ],
        ];
    }
}
