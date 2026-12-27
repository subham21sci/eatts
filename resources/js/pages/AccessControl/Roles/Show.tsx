import { Link, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Lock,
    Pencil,
    Power,
    Search,
    ShieldCheck,
    Users,
} from 'lucide-react';
import { type FormEvent, useEffect, useMemo, useRef, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateTime } from '@/lib/datetime';
import type { RoleAssignedUser, RolePermissionModule } from '@/types';

interface RoleShowProps {
    role: {
        id: number;
        name: string;
        display_name: string;
        description: string | null;
        guard_name: string;
        permissions_count: number;
        users_count: number;
        is_active: boolean;
        is_system: boolean;
        is_super_admin: boolean;
        created_at: string | null;
        updated_at: string | null;
    };
    assignedPermissionIds: number[];
    permissionModules: RolePermissionModule[];
    assignedUsers: RoleAssignedUser[];
    permissions: {
        canEdit: boolean;
        canSyncPermissions: boolean;
        canDeactivate: boolean;
        canActivate: boolean;
    };
}

function ModuleCheckbox({
    checked,
    indeterminate,
    disabled,
    onChange,
    label,
}: {
    checked: boolean;
    indeterminate: boolean;
    disabled: boolean;
    onChange: () => void;
    label: string;
}) {
    const ref = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (ref.current) {
            ref.current.indeterminate = indeterminate;
        }
    }, [indeterminate]);

    return (
        <input
            ref={ref}
            type="checkbox"
            checked={checked}
            disabled={disabled}
            onChange={onChange}
            aria-label={label}
            className="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 disabled:cursor-not-allowed disabled:opacity-50"
        />
    );
}

export default function RoleShow({
    role,
    assignedPermissionIds,
    permissionModules,
    assignedUsers,
    permissions: roleActions,
}: RoleShowProps) {
    const [permSearch, setPermSearch] = useState('');
    const [confirmAction, setConfirmAction] = useState<'deactivate' | 'activate' | null>(null);
    const [statusProcessing, setStatusProcessing] = useState(false);

    const { data, setData, put, processing, isDirty, errors } = useForm({
        permission_ids: assignedPermissionIds,
    });

    useEffect(() => {
        setData('permission_ids', assignedPermissionIds);
    }, [assignedPermissionIds]);

    const selectedSet = useMemo(() => new Set(data.permission_ids), [data.permission_ids]);

    const filteredModules = useMemo(() => {
        const query = permSearch.trim().toLowerCase();
        if (query === '') {
            return permissionModules;
        }

        return permissionModules
            .map((moduleGroup) => ({
                ...moduleGroup,
                permissions: moduleGroup.permissions.filter(
                    (perm) =>
                        moduleGroup.label.toLowerCase().includes(query) ||
                        perm.display_name.toLowerCase().includes(query) ||
                        perm.name.toLowerCase().includes(query) ||
                        (perm.description ?? '').toLowerCase().includes(query),
                ),
            }))
            .filter((moduleGroup) => moduleGroup.permissions.length > 0);
    }, [permissionModules, permSearch]);

    const togglePermission = (permId: number, canToggle: boolean) => {
        if (!roleActions.canSyncPermissions || !canToggle) {
            return;
        }

        const next = new Set(selectedSet);
        if (next.has(permId)) {
            next.delete(permId);
        } else {
            next.add(permId);
        }
        setData('permission_ids', Array.from(next));
    };

    const toggleModule = (moduleGroup: RolePermissionModule) => {
        if (!roleActions.canSyncPermissions) {
            return;
        }

        const toggleable = moduleGroup.permissions.filter((perm) =>
            selectedSet.has(perm.id) ? perm.can_remove : perm.can_assign,
        );

        if (toggleable.length === 0) {
            return;
        }

        const allToggleableSelected = toggleable.every((perm) => selectedSet.has(perm.id));
        const next = new Set(selectedSet);

        for (const perm of toggleable) {
            if (allToggleableSelected) {
                if (perm.can_remove) {
                    next.delete(perm.id);
                }
            } else if (perm.can_assign) {
                next.add(perm.id);
            }
        }

        setData('permission_ids', Array.from(next));
    };

    const handleSavePermissions = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        put(`/access-control/roles/${role.id}/permissions`, {
            preserveScroll: true,
        });
    };

    const handleConfirmStatusChange = () => {
        if (!confirmAction) {
            return;
        }

        setStatusProcessing(true);
        router.post(
            `/access-control/roles/${role.id}/${confirmAction}`,
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setStatusProcessing(false);
                    setConfirmAction(null);
                },
            },
        );
    };

    const totalPermissionCount = useMemo(
        () => permissionModules.reduce((sum, group) => sum + group.permissions.length, 0),
        [permissionModules],
    );

    return (
        <AppLayout title={role.display_name}>
            <div className="space-y-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <Link
                        href="/access-control/roles"
                        className="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 hover:text-slate-900"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        Back to Roles
                    </Link>

                    <div className="flex flex-wrap items-center gap-2">
                        {roleActions.canEdit && (
                            <Link href={`/access-control/roles/${role.id}/edit`}>
                                <Button variant="secondary" size="sm">
                                    <Pencil className="h-4 w-4" />
                                    Edit Metadata
                                </Button>
                            </Link>
                        )}
                        {roleActions.canDeactivate && (
                            <Button
                                variant="danger"
                                size="sm"
                                onClick={() => setConfirmAction('deactivate')}
                            >
                                <Power className="h-4 w-4" />
                                Deactivate
                            </Button>
                        )}
                        {roleActions.canActivate && (
                            <Button
                                variant="primary"
                                size="sm"
                                onClick={() => setConfirmAction('activate')}
                            >
                                <Power className="h-4 w-4" />
                                Reactivate
                            </Button>
                        )}
                    </div>
                </div>

                <Card className="p-6">
                    <div className="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
                        <div className="space-y-2">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="text-xl font-semibold text-slate-900">
                                    {role.display_name}
                                </h2>
                                {role.is_super_admin ? (
                                    <Badge tone="info">
                                        <ShieldCheck className="mr-1 h-3 w-3" />
                                        Super Admin
                                    </Badge>
                                ) : role.is_system ? (
                                    <Badge tone="neutral">
                                        <Lock className="mr-1 h-3 w-3" />
                                        System Role
                                    </Badge>
                                ) : null}
                                <Badge tone={role.is_active ? 'success' : 'danger'}>
                                    {role.is_active ? 'Active' : 'Inactive'}
                                </Badge>
                            </div>
                            <p className="font-mono text-xs text-slate-500">
                                {role.name} &middot; guard: {role.guard_name}
                            </p>
                            <p className="max-w-2xl text-sm text-slate-600">
                                {role.description || 'No description provided.'}
                            </p>
                        </div>

                        <div className="grid grid-cols-2 gap-3 sm:min-w-[260px]">
                            <div className="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3">
                                <p className="text-xs font-medium text-slate-500">
                                    Assigned Permissions
                                </p>
                                <p className="mt-1 text-2xl font-semibold tabular-nums text-slate-900">
                                    {role.permissions_count}
                                </p>
                            </div>
                            <div className="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3">
                                <p className="text-xs font-medium text-slate-500">Assigned Users</p>
                                <p className="mt-1 text-2xl font-semibold tabular-nums text-slate-900">
                                    {role.users_count}
                                </p>
                            </div>
                        </div>
                    </div>

                    {!role.is_active && (
                        <div className="mt-4 flex items-start gap-2.5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
                            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                            <span>
                                This role is currently <strong>inactive</strong> and grants no
                                effective permissions. All existing user assignments remain stored
                                and will be restored if the role is reactivated.
                            </span>
                        </div>
                    )}

                    {role.is_super_admin && (
                        <div className="mt-4 flex items-start gap-2.5 rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-3 text-xs text-indigo-800">
                            <ShieldCheck className="mt-0.5 h-4 w-4 shrink-0" />
                            <span>
                                Protected system role. It cannot be deactivated, deleted, or have
                                existing permissions removed.
                            </span>
                        </div>
                    )}

                    <div className="mt-4 flex flex-wrap gap-6 border-t border-slate-100 pt-4 text-xs text-slate-500">
                        <span>
                            Created:{' '}
                            {role.created_at ? `${formatDateTime(role.created_at)} IST` : '—'}
                        </span>
                        <span>
                            Updated:{' '}
                            {role.updated_at ? `${formatDateTime(role.updated_at)} IST` : '—'}
                        </span>
                    </div>
                </Card>

                <div className="grid grid-cols-1 gap-6 xl:grid-cols-3">
                    <form onSubmit={handleSavePermissions} className="space-y-4 xl:col-span-2">
                        <Card className="p-5">
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <h3 className="text-base font-semibold text-slate-900">
                                        Permission Assignments
                                    </h3>
                                    <p className="text-xs text-slate-500">
                                        {data.permission_ids.length} of {totalPermissionCount}{' '}
                                        permissions selected across {permissionModules.length}{' '}
                                        modules.
                                    </p>
                                </div>
                                {roleActions.canSyncPermissions && (
                                    <div className="flex items-center gap-2">
                                        {isDirty && (
                                            <span className="text-xs font-medium text-amber-600">
                                                Unsaved changes
                                            </span>
                                        )}
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={processing || !isDirty}
                                        >
                                            {processing ? 'Saving...' : 'Save Permissions'}
                                        </Button>
                                    </div>
                                )}
                            </div>

                            {errors.permission_ids && (
                                <p className="mt-3 text-xs text-rose-600">
                                    {errors.permission_ids}
                                </p>
                            )}

                            <div className="relative mt-4">
                                <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                                <Input
                                    value={permSearch}
                                    onChange={(event) => setPermSearch(event.target.value)}
                                    placeholder="Filter permissions or modules..."
                                    className="pl-9"
                                />
                            </div>
                        </Card>

                        {filteredModules.length === 0 ? (
                            <Card className="p-8 text-center text-sm text-slate-500">
                                No permissions match your search.
                            </Card>
                        ) : (
                            filteredModules.map((moduleGroup) => {
                                const selectedInModule = moduleGroup.permissions.filter((perm) =>
                                    selectedSet.has(perm.id),
                                ).length;
                                const totalInModule = moduleGroup.permissions.length;
                                const toggleableInModule = moduleGroup.permissions.filter((perm) =>
                                    selectedSet.has(perm.id) ? perm.can_remove : perm.can_assign,
                                );
                                const allChecked =
                                    totalInModule > 0 && selectedInModule === totalInModule;
                                const indeterminate =
                                    selectedInModule > 0 && selectedInModule < totalInModule;

                                return (
                                    <Card key={moduleGroup.module} className="overflow-hidden">
                                        <div className="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-5 py-3">
                                            <label className="flex cursor-pointer items-center gap-3">
                                                <ModuleCheckbox
                                                    checked={allChecked}
                                                    indeterminate={indeterminate}
                                                    disabled={
                                                        !roleActions.canSyncPermissions ||
                                                        toggleableInModule.length === 0
                                                    }
                                                    onChange={() => toggleModule(moduleGroup)}
                                                    label={`Select all ${moduleGroup.label} permissions`}
                                                />
                                                <span className="text-sm font-semibold text-slate-800">
                                                    {moduleGroup.label}
                                                </span>
                                            </label>
                                            <span className="text-xs font-medium tabular-nums text-slate-500">
                                                {selectedInModule}/{totalInModule} selected
                                            </span>
                                        </div>

                                        <div className="grid grid-cols-1 gap-px bg-slate-100 sm:grid-cols-2">
                                            {moduleGroup.permissions.map((perm) => {
                                                const isChecked = selectedSet.has(perm.id);
                                                const canToggle = isChecked
                                                    ? perm.can_remove
                                                    : perm.can_assign;
                                                const disabled =
                                                    !roleActions.canSyncPermissions || !canToggle;

                                                return (
                                                    <label
                                                        key={perm.id}
                                                        className={`flex items-start gap-3 bg-white px-5 py-3.5 transition ${
                                                            disabled
                                                                ? 'cursor-not-allowed opacity-75'
                                                                : 'cursor-pointer hover:bg-slate-50'
                                                        }`}
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            checked={isChecked}
                                                            disabled={disabled}
                                                            onChange={() =>
                                                                togglePermission(perm.id, canToggle)
                                                            }
                                                            className="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 disabled:cursor-not-allowed disabled:opacity-50"
                                                        />
                                                        <div className="min-w-0 flex-1">
                                                            <div className="flex flex-wrap items-center gap-1.5">
                                                                <span className="text-sm font-medium text-slate-900">
                                                                    {perm.display_name}
                                                                </span>
                                                                {!perm.is_active && (
                                                                    <Badge tone="danger">
                                                                        Inactive
                                                                    </Badge>
                                                                )}
                                                            </div>
                                                            <p className="mt-0.5 font-mono text-[11px] text-slate-500">
                                                                {perm.name}
                                                            </p>
                                                            {perm.description && (
                                                                <p className="mt-1 text-xs text-slate-500">
                                                                    {perm.description}
                                                                </p>
                                                            )}
                                                        </div>
                                                    </label>
                                                );
                                            })}
                                        </div>
                                    </Card>
                                );
                            })
                        )}
                    </form>

                    <div className="space-y-4">
                        <Card className="p-5">
                            <div className="mb-3 flex items-center gap-2">
                                <Users className="h-4 w-4 text-slate-400" />
                                <h3 className="text-base font-semibold text-slate-900">
                                    Assigned Users
                                </h3>
                                <span className="ml-auto text-xs font-medium tabular-nums text-slate-500">
                                    {role.users_count}
                                </span>
                            </div>

                            {assignedUsers.length === 0 ? (
                                <p className="text-sm text-slate-500">
                                    No users are currently assigned to this role.
                                </p>
                            ) : (
                                <ul className="divide-y divide-slate-100">
                                    {assignedUsers.map((user) => (
                                        <li
                                            key={user.id}
                                            className="flex items-center justify-between gap-2 py-2.5"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium text-slate-900">
                                                    {user.name}
                                                </p>
                                                <p className="truncate text-xs text-slate-500">
                                                    {user.email}
                                                </p>
                                            </div>
                                            <Badge tone={user.is_active ? 'success' : 'neutral'}>
                                                {user.is_active ? 'Active' : 'Inactive'}
                                            </Badge>
                                        </li>
                                    ))}
                                </ul>
                            )}

                            {role.users_count > assignedUsers.length && (
                                <p className="mt-3 text-xs text-slate-400">
                                    Showing first {assignedUsers.length} of {role.users_count}{' '}
                                    assigned users.
                                </p>
                            )}
                        </Card>
                    </div>
                </div>
            </div>

            {confirmAction && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                    <Card className="w-full max-w-md p-6">
                        <div className="flex items-start gap-3">
                            <div
                                className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-full ${
                                    confirmAction === 'deactivate'
                                        ? 'bg-rose-100 text-rose-600'
                                        : 'bg-indigo-100 text-indigo-600'
                                }`}
                            >
                                <AlertTriangle className="h-5 w-5" />
                            </div>
                            <div>
                                <h3 className="text-base font-semibold text-slate-900">
                                    {confirmAction === 'deactivate'
                                        ? `Deactivate "${role.display_name}"?`
                                        : `Reactivate "${role.display_name}"?`}
                                </h3>
                                <p className="mt-1.5 text-sm text-slate-600">
                                    {confirmAction === 'deactivate'
                                        ? 'Deactivating this role immediately removes its effective permissions from all assigned users. All user-role and permission assignments remain stored for history and can be restored later.'
                                        : 'Reactivating this role immediately restores its assigned permissions for all active users who hold it.'}
                                </p>
                            </div>
                        </div>

                        <div className="mt-6 flex items-center justify-end gap-3">
                            <Button
                                variant="secondary"
                                size="sm"
                                disabled={statusProcessing}
                                onClick={() => setConfirmAction(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                variant={confirmAction === 'deactivate' ? 'danger' : 'primary'}
                                size="sm"
                                disabled={statusProcessing}
                                onClick={handleConfirmStatusChange}
                            >
                                {statusProcessing
                                    ? 'Processing...'
                                    : confirmAction === 'deactivate'
                                      ? 'Confirm Deactivation'
                                      : 'Confirm Reactivation'}
                            </Button>
                        </div>
                    </Card>
                </div>
            )}
        </AppLayout>
    );
}
