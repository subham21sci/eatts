import { Link, router } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Info, Lock, Pencil, Power, ShieldCheck, Users } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateTime } from '@/lib/datetime';
import type { PermissionRoleUsage, PermissionUserUsage } from '@/types';

interface PermissionShowProps {
    permission: {
        id: number;
        name: string;
        display_name: string;
        module: string;
        module_label: string;
        description: string | null;
        guard_name: string;
        is_active: boolean;
        is_system: boolean;
        created_at: string | null;
        updated_at: string | null;
    };
    roles: PermissionRoleUsage[];
    directUsers: PermissionUserUsage[];
    directUsersTotal: number;
    inheritedUsers: PermissionUserUsage[];
    inheritedUsersTotal: number;
    canViewRoles: boolean;
    actions: {
        canEdit: boolean;
        canDeactivate: boolean;
        canActivate: boolean;
    };
}

export default function PermissionShow({
    permission,
    roles,
    directUsers,
    directUsersTotal,
    inheritedUsers,
    inheritedUsersTotal,
    canViewRoles,
    actions,
}: PermissionShowProps) {
    const [confirmAction, setConfirmAction] = useState<'deactivate' | 'activate' | null>(null);
    const [statusProcessing, setStatusProcessing] = useState(false);

    const handleConfirmStatusChange = () => {
        if (!confirmAction) {
            return;
        }

        setStatusProcessing(true);
        router.post(
            `/access-control/permissions/${permission.id}/${confirmAction}`,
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

    return (
        <AppLayout title={permission.display_name}>
            <div className="space-y-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <Link
                        href="/access-control/permissions"
                        className="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 hover:text-slate-900"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        Back to Permissions
                    </Link>

                    <div className="flex flex-wrap items-center gap-2">
                        {actions.canEdit && (
                            <Link href={`/access-control/permissions/${permission.id}/edit`}>
                                <Button variant="secondary" size="sm">
                                    <Pencil className="h-4 w-4" />
                                    Edit Metadata
                                </Button>
                            </Link>
                        )}
                        {actions.canDeactivate && (
                            <Button
                                variant="danger"
                                size="sm"
                                onClick={() => setConfirmAction('deactivate')}
                            >
                                <Power className="h-4 w-4" />
                                Deactivate
                            </Button>
                        )}
                        {actions.canActivate && (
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
                                    {permission.display_name}
                                </h2>
                                <Badge tone="info">{permission.module_label}</Badge>
                                {permission.is_system && (
                                    <Badge tone="neutral">
                                        <Lock className="mr-1 h-3 w-3" />
                                        System Permission
                                    </Badge>
                                )}
                                <Badge tone={permission.is_active ? 'success' : 'danger'}>
                                    {permission.is_active ? 'Active' : 'Inactive'}
                                </Badge>
                            </div>
                            <p className="font-mono text-xs text-slate-500">
                                {permission.name} &middot; guard: {permission.guard_name}
                            </p>
                            <p className="max-w-2xl text-sm text-slate-600">
                                {permission.description || 'No description provided.'}
                            </p>
                        </div>

                        <div className="grid grid-cols-3 gap-3 sm:min-w-[320px]">
                            <div className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-3 text-center">
                                <p className="text-xs text-slate-500">Roles</p>
                                <p className="mt-1 text-xl font-semibold tabular-nums text-slate-900">
                                    {roles.length}
                                </p>
                            </div>
                            <div className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-3 text-center">
                                <p className="text-xs text-slate-500">Direct</p>
                                <p className="mt-1 text-xl font-semibold tabular-nums text-slate-900">
                                    {directUsersTotal}
                                </p>
                            </div>
                            <div className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-3 text-center">
                                <p className="text-xs text-slate-500">Via Roles</p>
                                <p className="mt-1 text-xl font-semibold tabular-nums text-slate-900">
                                    {inheritedUsersTotal}
                                </p>
                            </div>
                        </div>
                    </div>

                    {!permission.is_active && (
                        <div className="mt-4 flex items-start gap-2.5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
                            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                            <span>
                                This permission is <strong>inactive</strong> and authorizes no
                                operation — even for direct user grants. Existing assignments are
                                preserved for historical traceability and restore when reactivated.
                            </span>
                        </div>
                    )}

                    {!permission.is_system && (
                        <div className="mt-4 flex items-start gap-2.5 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600">
                            <Info className="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                            <span>
                                Custom permissions only control access where backend Policies,
                                Gates, or controllers explicitly check{' '}
                                <code className="font-mono">{permission.name}</code>.
                            </span>
                        </div>
                    )}

                    <div className="mt-4 flex flex-wrap gap-6 border-t border-slate-100 pt-4 text-xs text-slate-500">
                        <span>
                            Created:{' '}
                            {permission.created_at
                                ? `${formatDateTime(permission.created_at)} IST`
                                : '—'}
                        </span>
                        <span>
                            Updated:{' '}
                            {permission.updated_at
                                ? `${formatDateTime(permission.updated_at)} IST`
                                : '—'}
                        </span>
                    </div>
                </Card>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="p-5">
                        <div className="mb-3 flex items-center gap-2">
                            <ShieldCheck className="h-4 w-4 text-slate-400" />
                            <h3 className="text-base font-semibold text-slate-900">
                                Roles Using Permission
                            </h3>
                        </div>

                        {roles.length === 0 ? (
                            <p className="text-sm text-slate-500">
                                No roles currently hold this permission.
                            </p>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {roles.map((role) => (
                                    <li
                                        key={role.id}
                                        className="flex items-center justify-between gap-2 py-2.5"
                                    >
                                        <div className="min-w-0">
                                            {canViewRoles ? (
                                                <Link
                                                    href={`/access-control/roles/${role.id}`}
                                                    className="truncate text-sm font-medium text-indigo-600 hover:text-indigo-500"
                                                >
                                                    {role.display_name}
                                                </Link>
                                            ) : (
                                                <p className="truncate text-sm font-medium text-slate-900">
                                                    {role.display_name}
                                                </p>
                                            )}
                                            <p className="font-mono text-[11px] text-slate-500">
                                                {role.name} &middot; {role.users_count} user(s)
                                            </p>
                                        </div>
                                        <Badge tone={role.is_active ? 'success' : 'danger'}>
                                            {role.is_active ? 'Active' : 'Inactive'}
                                        </Badge>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    <Card className="p-5">
                        <div className="mb-3 flex items-center gap-2">
                            <Users className="h-4 w-4 text-slate-400" />
                            <h3 className="text-base font-semibold text-slate-900">
                                Direct User Grants
                            </h3>
                            <span className="ml-auto text-xs tabular-nums text-slate-500">
                                {directUsersTotal}
                            </span>
                        </div>

                        {directUsers.length === 0 ? (
                            <p className="text-sm text-slate-500">
                                No users hold this permission directly.
                            </p>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {directUsers.map((user) => (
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
                    </Card>

                    <Card className="p-5">
                        <div className="mb-3 flex items-center gap-2">
                            <Users className="h-4 w-4 text-slate-400" />
                            <h3 className="text-base font-semibold text-slate-900">
                                Inherited via Roles
                            </h3>
                            <span className="ml-auto text-xs tabular-nums text-slate-500">
                                {inheritedUsersTotal}
                            </span>
                        </div>

                        {inheritedUsers.length === 0 ? (
                            <p className="text-sm text-slate-500">
                                No users inherit this permission through roles.
                            </p>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {inheritedUsers.map((user) => (
                                    <li key={user.id} className="space-y-1 py-2.5">
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="truncate text-sm font-medium text-slate-900">
                                                {user.name}
                                            </p>
                                            <Badge tone={user.is_active ? 'success' : 'neutral'}>
                                                {user.is_active ? 'Active' : 'Inactive'}
                                            </Badge>
                                        </div>
                                        <p className="truncate text-xs text-slate-500">
                                            {user.email}
                                        </p>
                                        <div className="flex flex-wrap gap-1 pt-0.5">
                                            {(user.via_roles ?? []).map((r) => (
                                                <Badge
                                                    key={r.name}
                                                    tone={r.is_active ? 'info' : 'warning'}
                                                >
                                                    {r.display_name}
                                                    {!r.is_active ? ' (inactive)' : ''}
                                                </Badge>
                                            ))}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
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
                                        ? `Deactivate "${permission.display_name}"?`
                                        : `Reactivate "${permission.display_name}"?`}
                                </h3>
                                <p className="mt-1.5 text-sm text-slate-600">
                                    {confirmAction === 'deactivate'
                                        ? 'Deactivating this permission immediately revokes it from all roles and direct user grants. Existing assignments stay stored for history.'
                                        : 'Reactivating this permission immediately restores access for all active roles and direct user grants that hold it.'}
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
