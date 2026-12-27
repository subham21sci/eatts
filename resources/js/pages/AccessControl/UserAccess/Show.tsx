import { Link, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    History,
    KeyRound,
    Lock,
    Search,
    ShieldCheck,
    UserCheck,
} from 'lucide-react';
import { type FormEvent, useEffect, useMemo, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateTime } from '@/lib/datetime';
import type {
    UserAccessHistoryItem,
    UserAccessRoleOption,
    UserDirectPermissionModule,
    UserEffectivePermissionItem,
} from '@/types';

type TabKey = 'roles' | 'direct' | 'effective' | 'history';

interface UserAccessShowProps {
    targetUser: {
        id: number;
        name: string;
        email: string;
        is_active: boolean;
        employee: {
            id: number;
            employee_code: string;
            job_title: string | null;
            is_active: boolean;
        } | null;
    };
    assignedRoleIds: number[];
    allRoles: UserAccessRoleOption[];
    directPermissionIds: number[];
    directPermissionModules: UserDirectPermissionModule[];
    effectivePermissions: UserEffectivePermissionItem[];
    accessHistory: UserAccessHistoryItem[];
    canManage: boolean;
}

export default function UserAccessShow({
    targetUser,
    assignedRoleIds,
    allRoles,
    directPermissionIds,
    directPermissionModules,
    effectivePermissions,
    accessHistory,
    canManage,
}: UserAccessShowProps) {
    const [activeTab, setActiveTab] = useState<TabKey>('roles');
    const [permSearch, setPermSearch] = useState('');
    const [effectiveSearch, setEffectiveSearch] = useState('');
    const [confirmSuperAdminSave, setConfirmSuperAdminSave] = useState(false);

    const roleForm = useForm({ role_ids: assignedRoleIds });
    const permForm = useForm({ permission_ids: directPermissionIds });

    useEffect(() => {
        roleForm.setData('role_ids', assignedRoleIds);
    }, [assignedRoleIds]);

    useEffect(() => {
        permForm.setData('permission_ids', directPermissionIds);
    }, [directPermissionIds]);

    const selectedRoleSet = useMemo(() => new Set(roleForm.data.role_ids), [roleForm.data.role_ids]);
    const selectedPermSet = useMemo(
        () => new Set(permForm.data.permission_ids),
        [permForm.data.permission_ids],
    );

    const superAdminRole = useMemo(() => allRoles.find((r) => r.is_super_admin), [allRoles]);
    const superAdminChanged = useMemo(() => {
        if (!superAdminRole) {
            return false;
        }
        const had = assignedRoleIds.includes(superAdminRole.id);
        const has = selectedRoleSet.has(superAdminRole.id);
        return had !== has;
    }, [superAdminRole, assignedRoleIds, selectedRoleSet]);

    const toggleRole = (role: UserAccessRoleOption) => {
        const isSelected = selectedRoleSet.has(role.id);
        if (!canManage || (isSelected ? !role.can_remove : !role.can_assign)) {
            return;
        }

        const next = new Set(selectedRoleSet);
        if (isSelected) {
            next.delete(role.id);
        } else {
            next.add(role.id);
        }
        roleForm.setData('role_ids', Array.from(next));
    };

    const submitRoles = (event?: FormEvent<HTMLFormElement>) => {
        event?.preventDefault();
        if (superAdminChanged && !confirmSuperAdminSave) {
            setConfirmSuperAdminSave(true);
            return;
        }
        roleForm.put(`/access-control/users/${targetUser.id}/roles`, {
            preserveScroll: true,
            onFinish: () => setConfirmSuperAdminSave(false),
        });
    };

    const toggleDirectPerm = (permId: number, canToggle: boolean) => {
        if (!canManage || !canToggle) {
            return;
        }
        const next = new Set(selectedPermSet);
        if (next.has(permId)) {
            next.delete(permId);
        } else {
            next.add(permId);
        }
        permForm.setData('permission_ids', Array.from(next));
    };

    const submitDirectPerms = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        permForm.put(`/access-control/users/${targetUser.id}/permissions`, {
            preserveScroll: true,
        });
    };

    const filteredDirectModules = useMemo(() => {
        const q = permSearch.trim().toLowerCase();
        if (!q) {
            return directPermissionModules;
        }
        return directPermissionModules
            .map((group) => ({
                ...group,
                permissions: group.permissions.filter(
                    (p) =>
                        group.label.toLowerCase().includes(q) ||
                        p.display_name.toLowerCase().includes(q) ||
                        p.name.toLowerCase().includes(q),
                ),
            }))
            .filter((g) => g.permissions.length > 0);
    }, [directPermissionModules, permSearch]);

    const filteredEffective = useMemo(() => {
        const q = effectiveSearch.trim().toLowerCase();
        if (!q) {
            return effectivePermissions;
        }
        return effectivePermissions.filter(
            (p) =>
                p.display_name.toLowerCase().includes(q) ||
                p.name.toLowerCase().includes(q) ||
                p.module_label.toLowerCase().includes(q) ||
                p.sources.some((s) => s.label.toLowerCase().includes(q)),
        );
    }, [effectivePermissions, effectiveSearch]);

    const tabs: Array<{ key: TabKey; label: string; count?: number; icon: typeof ShieldCheck }> = [
        { key: 'roles', label: 'Assigned Roles', count: assignedRoleIds.length, icon: ShieldCheck },
        {
            key: 'direct',
            label: 'Direct Permissions',
            count: directPermissionIds.length,
            icon: KeyRound,
        },
        {
            key: 'effective',
            label: 'Effective Permissions',
            count: effectivePermissions.length,
            icon: UserCheck,
        },
        { key: 'history', label: 'Access History', count: accessHistory.length, icon: History },
    ];

    return (
        <AppLayout title={`Access: ${targetUser.name}`}>
            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        href="/access-control/users"
                        className="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 hover:text-slate-900"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        Back to User Access
                    </Link>

                    {targetUser.employee && (
                        <Link
                            href={`/employees/${targetUser.employee.id}`}
                            className="text-xs font-medium text-indigo-600 hover:text-indigo-500"
                        >
                            View Employee Profile ({targetUser.employee.employee_code})
                        </Link>
                    )}
                </div>

                <Card className="p-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="text-xl font-semibold text-slate-900">
                                    {targetUser.name}
                                </h2>
                                <Badge tone={targetUser.is_active ? 'success' : 'danger'}>
                                    {targetUser.is_active ? 'Active' : 'Inactive'}
                                </Badge>
                            </div>
                            <p className="mt-1 text-sm text-slate-500">
                                {targetUser.email}
                                {targetUser.employee?.job_title
                                    ? ` · ${targetUser.employee.job_title}`
                                    : ''}
                            </p>
                        </div>

                        <div className="grid grid-cols-3 gap-3 sm:min-w-[300px]">
                            <div className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-center">
                                <p className="text-[11px] text-slate-500">Roles</p>
                                <p className="text-lg font-semibold tabular-nums text-slate-900">
                                    {assignedRoleIds.length}
                                </p>
                            </div>
                            <div className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-center">
                                <p className="text-[11px] text-slate-500">Direct</p>
                                <p className="text-lg font-semibold tabular-nums text-slate-900">
                                    {directPermissionIds.length}
                                </p>
                            </div>
                            <div className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-center">
                                <p className="text-[11px] text-slate-500">Effective</p>
                                <p className="text-lg font-semibold tabular-nums text-slate-900">
                                    {effectivePermissions.length}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="mt-6 flex flex-wrap gap-1 border-b border-slate-200">
                        {tabs.map((tab) => {
                            const Icon = tab.icon;
                            const active = activeTab === tab.key;
                            return (
                                <button
                                    key={tab.key}
                                    type="button"
                                    onClick={() => setActiveTab(tab.key)}
                                    className={`inline-flex cursor-pointer items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-medium transition ${
                                        active
                                            ? 'border-indigo-600 text-indigo-600'
                                            : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700'
                                    }`}
                                >
                                    <Icon className="h-4 w-4" />
                                    {tab.label}
                                    {tab.count !== undefined && (
                                        <span
                                            className={`rounded-full px-2 py-0.5 text-[11px] tabular-nums ${
                                                active
                                                    ? 'bg-indigo-50 text-indigo-700'
                                                    : 'bg-slate-100 text-slate-600'
                                            }`}
                                        >
                                            {tab.count}
                                        </span>
                                    )}
                                </button>
                            );
                        })}
                    </div>
                </Card>

                {activeTab === 'roles' && (
                    <form onSubmit={submitRoles} className="space-y-4">
                        <Card className="p-5">
                            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h3 className="text-base font-semibold text-slate-900">
                                        Assigned Roles
                                    </h3>
                                    <p className="text-xs text-slate-500">
                                        Users may hold multiple active roles simultaneously.
                                        Inactive roles contribute no permissions until reactivated.
                                    </p>
                                </div>
                                {canManage && (
                                    <Button
                                        type="submit"
                                        size="sm"
                                        disabled={roleForm.processing || !roleForm.isDirty}
                                    >
                                        {roleForm.processing ? 'Saving...' : 'Save Roles'}
                                    </Button>
                                )}
                            </div>

                            <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                {allRoles.map((role) => {
                                    const isChecked = selectedRoleSet.has(role.id);
                                    const canToggle = isChecked ? role.can_remove : role.can_assign;
                                    const disabled = !canManage || !canToggle;

                                    return (
                                        <label
                                            key={role.id}
                                            className={`flex items-start gap-3 rounded-lg border p-4 transition ${
                                                isChecked
                                                    ? 'border-indigo-300 bg-indigo-50/40'
                                                    : 'border-slate-200 bg-white'
                                            } ${
                                                disabled
                                                    ? 'cursor-not-allowed opacity-75'
                                                    : 'cursor-pointer hover:border-indigo-300'
                                            }`}
                                        >
                                            <input
                                                type="checkbox"
                                                checked={isChecked}
                                                disabled={disabled}
                                                onChange={() => toggleRole(role)}
                                                className="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 disabled:cursor-not-allowed disabled:opacity-50"
                                            />
                                            <div className="min-w-0 flex-1">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <span className="text-sm font-semibold text-slate-900">
                                                        {role.display_name}
                                                    </span>
                                                    {role.is_super_admin ? (
                                                        <Badge tone="info">
                                                            <ShieldCheck className="mr-1 h-3 w-3" />
                                                            Super Admin
                                                        </Badge>
                                                    ) : role.is_system ? (
                                                        <Badge tone="neutral">
                                                            <Lock className="mr-1 h-3 w-3" />
                                                            System
                                                        </Badge>
                                                    ) : null}
                                                    {!role.is_active && (
                                                        <Badge tone="danger">Inactive</Badge>
                                                    )}
                                                </div>
                                                <p className="mt-0.5 font-mono text-[11px] text-slate-500">
                                                    {role.name} &middot; {role.permissions_count}{' '}
                                                    permission(s)
                                                </p>
                                                {role.description && (
                                                    <p className="mt-1 text-xs text-slate-600">
                                                        {role.description}
                                                    </p>
                                                )}
                                            </div>
                                        </label>
                                    );
                                })}
                            </div>
                        </Card>
                    </form>
                )}

                {activeTab === 'direct' && (
                    <form onSubmit={submitDirectPerms} className="space-y-4">
                        <Card className="p-5">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h3 className="text-base font-semibold text-slate-900">
                                        Direct Permissions (Additive)
                                    </h3>
                                    <p className="text-xs text-slate-500">
                                        Direct permissions add to role-inherited access. Revoking a
                                        direct grant never removes permissions inherited from a
                                        role.
                                    </p>
                                </div>
                                {canManage && (
                                    <Button
                                        type="submit"
                                        size="sm"
                                        disabled={permForm.processing || !permForm.isDirty}
                                    >
                                        {permForm.processing
                                            ? 'Saving...'
                                            : 'Save Direct Permissions'}
                                    </Button>
                                )}
                            </div>

                            <div className="relative mt-4">
                                <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                                <Input
                                    value={permSearch}
                                    onChange={(event) => setPermSearch(event.target.value)}
                                    placeholder="Filter direct permissions or modules..."
                                    className="pl-9"
                                />
                            </div>
                        </Card>

                        {filteredDirectModules.map((group) => (
                            <Card key={group.module} className="overflow-hidden">
                                <div className="border-b border-slate-200 bg-slate-50 px-5 py-2.5 text-sm font-semibold text-slate-800">
                                    {group.label}
                                </div>
                                <div className="grid grid-cols-1 gap-px bg-slate-100 sm:grid-cols-2">
                                    {group.permissions.map((perm) => {
                                        const isChecked = selectedPermSet.has(perm.id);
                                        const canToggle = isChecked
                                            ? perm.can_remove
                                            : perm.can_assign;
                                        const disabled = !canManage || !canToggle;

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
                                                        toggleDirectPerm(perm.id, canToggle)
                                                    }
                                                    className="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 disabled:cursor-not-allowed disabled:opacity-50"
                                                />
                                                <div className="min-w-0 flex-1">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <span className="text-sm font-medium text-slate-900">
                                                            {perm.display_name}
                                                        </span>
                                                        {perm.is_inherited && (
                                                            <Badge tone="info">Via Role</Badge>
                                                        )}
                                                        {!perm.is_active && (
                                                            <Badge tone="danger">Inactive</Badge>
                                                        )}
                                                    </div>
                                                    <p className="mt-0.5 font-mono text-[11px] text-slate-500">
                                                        {perm.name}
                                                    </p>
                                                </div>
                                            </label>
                                        );
                                    })}
                                </div>
                            </Card>
                        ))}
                    </form>
                )}

                {activeTab === 'effective' && (
                    <Card className="overflow-hidden">
                        <div className="border-b border-slate-200 p-5">
                            <div className="relative max-w-md">
                                <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                                <Input
                                    value={effectiveSearch}
                                    onChange={(event) => setEffectiveSearch(event.target.value)}
                                    placeholder="Search effective permissions or source role..."
                                    className="pl-9"
                                />
                            </div>
                        </div>

                        {filteredEffective.length === 0 ? (
                            <p className="px-5 py-12 text-center text-sm text-slate-500">
                                No active effective permissions match the search.
                            </p>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {filteredEffective.map((perm) => (
                                    <li
                                        key={perm.id}
                                        className="flex flex-col gap-2 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <div>
                                            <p className="text-sm font-medium text-slate-900">
                                                {perm.display_name}
                                            </p>
                                            <p className="font-mono text-[11px] text-slate-500">
                                                {perm.name} &middot; {perm.module_label}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-1.5">
                                            {perm.sources.map((src, idx) => (
                                                <Badge
                                                    key={`${perm.id}-${src.type}-${idx}`}
                                                    tone={
                                                        src.type === 'direct' ? 'success' : 'info'
                                                    }
                                                >
                                                    {src.label}
                                                </Badge>
                                            ))}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                )}

                {activeTab === 'history' && (
                    <Card className="overflow-hidden">
                        {accessHistory.length === 0 ? (
                            <p className="px-5 py-12 text-center text-sm text-slate-500">
                                No access-control changes have been recorded for this user yet.
                            </p>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {accessHistory.map((item) => (
                                    <li key={item.id} className="space-y-1.5 px-5 py-4 text-sm">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex items-center gap-2">
                                                <Badge tone="neutral">{item.event}</Badge>
                                                <span className="text-xs text-slate-500">
                                                    by{' '}
                                                    {item.actor
                                                        ? `${item.actor.name} (${item.actor.email})`
                                                        : 'System CLI'}
                                                </span>
                                            </div>
                                            <span className="text-xs text-slate-400">
                                                {item.created_at
                                                    ? `${formatDateTime(item.created_at)} IST`
                                                    : '—'}
                                            </span>
                                        </div>
                                        {(item.old_values || item.new_values) && (
                                            <div className="grid grid-cols-1 gap-2 rounded-lg bg-slate-50 p-3 font-mono text-[11px] text-slate-600 sm:grid-cols-2">
                                                <div>
                                                    <span className="font-semibold text-slate-500">
                                                        Before:{' '}
                                                    </span>
                                                    {JSON.stringify(item.old_values ?? {})}
                                                </div>
                                                <div>
                                                    <span className="font-semibold text-slate-500">
                                                        After:{' '}
                                                    </span>
                                                    {JSON.stringify(item.new_values ?? {})}
                                                </div>
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                )}
            </div>

            {confirmSuperAdminSave && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                    <Card className="w-full max-w-md p-6">
                        <div className="flex items-start gap-3">
                            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-600">
                                <AlertTriangle className="h-5 w-5" />
                            </div>
                            <div>
                                <h3 className="text-base font-semibold text-slate-900">
                                    Confirm Super Admin Role Change
                                </h3>
                                <p className="mt-1.5 text-sm text-slate-600">
                                    You are modifying the protected <strong>Super Admin</strong>{' '}
                                    assignment for <strong>{targetUser.email}</strong>. The backend
                                    prevents removing the last active Super Admin account.
                                </p>
                            </div>
                        </div>
                        <div className="mt-6 flex items-center justify-end gap-3">
                            <Button
                                variant="secondary"
                                size="sm"
                                disabled={roleForm.processing}
                                onClick={() => setConfirmSuperAdminSave(false)}
                            >
                                Cancel
                            </Button>
                            <Button
                                variant="danger"
                                size="sm"
                                disabled={roleForm.processing}
                                onClick={() => submitRoles()}
                            >
                                {roleForm.processing ? 'Saving...' : 'Confirm Change'}
                            </Button>
                        </div>
                    </Card>
                </div>
            )}
        </AppLayout>
    );
}
