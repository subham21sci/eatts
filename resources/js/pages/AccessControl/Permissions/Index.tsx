import { Link, router } from '@inertiajs/react';
import { Lock, Plus, Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { AppLayout } from '@/layouts/AppLayout';
import type { Paginated, PermissionListItem, SelectOption } from '@/types';

interface PermissionsIndexProps {
    permissions: Paginated<PermissionListItem>;
    modules: SelectOption[];
    filters: {
        search: string;
        module: string;
        status: string;
    };
    canCreate: boolean;
}

export default function PermissionsIndex({
    permissions,
    modules,
    filters,
    canCreate,
}: PermissionsIndexProps) {
    const [search, setSearch] = useState(filters.search);
    const [module, setModule] = useState(filters.module);
    const [status, setStatus] = useState(filters.status);

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/access-control/permissions',
            { search, module, status },
            { preserveState: true, replace: true },
        );
    };

    const handleReset = () => {
        setSearch('');
        setModule('');
        setStatus('');
        router.get('/access-control/permissions', {}, { replace: true });
    };

    return (
        <AppLayout title="Permissions">
            <div className="space-y-5">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <p className="text-sm text-slate-500">
                        Showing {permissions.from ?? 0}–{permissions.to ?? 0} of{' '}
                        {permissions.total} permissions.
                    </p>
                    {canCreate && (
                        <Link href="/access-control/permissions/create">
                            <Button>
                                <Plus className="h-4 w-4" />
                                Create Permission
                            </Button>
                        </Link>
                    )}
                </div>

                <Card className="p-4">
                    <form
                        onSubmit={handleFilter}
                        className="grid grid-cols-1 gap-3 md:grid-cols-12"
                    >
                        <div className="relative md:col-span-5">
                            <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                            <Input
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Search technical name, display name, or description..."
                                className="pl-9"
                            />
                        </div>
                        <div className="md:col-span-2">
                            <select
                                value={module}
                                onChange={(event) => setModule(event.target.value)}
                                aria-label="Filter by module"
                                className="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                <option value="">All modules</option>
                                {modules.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="md:col-span-2">
                            <select
                                value={status}
                                onChange={(event) => setStatus(event.target.value)}
                                aria-label="Filter by status"
                                className="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                <option value="">All statuses</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        <div className="flex gap-2 md:col-span-3">
                            <Button type="submit" className="flex-1">
                                Filter
                            </Button>
                            <Button type="button" variant="secondary" onClick={handleReset}>
                                Reset
                            </Button>
                        </div>
                    </form>
                </Card>

                <Card className="overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead className="bg-slate-50 text-xs font-medium tracking-wide text-slate-500 uppercase">
                                <tr>
                                    <th className="px-4 py-3">Permission</th>
                                    <th className="px-4 py-3">Module</th>
                                    <th className="px-4 py-3">Description</th>
                                    <th className="px-4 py-3 text-center">Roles</th>
                                    <th className="px-4 py-3 text-center">Direct Users</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {permissions.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-12 text-center text-sm text-slate-500"
                                        >
                                            No permissions match the current filters.
                                        </td>
                                    </tr>
                                ) : (
                                    permissions.data.map((permission) => (
                                        <tr key={permission.id} className="hover:bg-slate-50/70">
                                            <td className="px-4 py-3">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Link
                                                        href={`/access-control/permissions/${permission.id}`}
                                                        className="font-medium text-slate-900 hover:text-indigo-600"
                                                    >
                                                        {permission.display_name}
                                                    </Link>
                                                    {permission.is_system && (
                                                        <Badge tone="neutral">
                                                            <Lock className="mr-1 h-3 w-3" />
                                                            System
                                                        </Badge>
                                                    )}
                                                </div>
                                                <p className="mt-0.5 font-mono text-xs text-slate-500">
                                                    {permission.name}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <Badge tone="info">{permission.module_label}</Badge>
                                            </td>
                                            <td className="max-w-xs px-4 py-3 text-slate-600">
                                                <p className="line-clamp-2 text-xs">
                                                    {permission.description || '—'}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 text-center font-medium tabular-nums text-slate-700">
                                                {permission.roles_count}
                                            </td>
                                            <td className="px-4 py-3 text-center font-medium tabular-nums text-slate-700">
                                                {permission.direct_users_count}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge
                                                    tone={
                                                        permission.is_active ? 'success' : 'danger'
                                                    }
                                                >
                                                    {permission.is_active ? 'Active' : 'Inactive'}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-right whitespace-nowrap">
                                                <div className="inline-flex items-center gap-2">
                                                    <Link
                                                        href={`/access-control/permissions/${permission.id}`}
                                                        className="text-xs font-medium text-indigo-600 hover:text-indigo-500"
                                                    >
                                                        View
                                                    </Link>
                                                    {permission.can_edit && (
                                                        <Link
                                                            href={`/access-control/permissions/${permission.id}/edit`}
                                                            className="text-xs font-medium text-slate-600 hover:text-slate-900"
                                                        >
                                                            Edit
                                                        </Link>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {permissions.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-4 py-3">
                            <p className="text-xs text-slate-500">
                                Page {permissions.current_page} of {permissions.last_page}
                            </p>
                            <div className="flex flex-wrap gap-1">
                                {permissions.links.map((link, index) => (
                                    <Link
                                        key={`${link.label}-${index}`}
                                        href={link.url ?? '#'}
                                        preserveScroll
                                        className={`rounded-md px-2.5 py-1 text-xs font-medium transition ${
                                            link.active
                                                ? 'bg-indigo-600 text-white'
                                                : link.url
                                                  ? 'text-slate-600 hover:bg-slate-100'
                                                  : 'pointer-events-none text-slate-300'
                                        }`}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                    />
                                ))}
                            </div>
                        </div>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
