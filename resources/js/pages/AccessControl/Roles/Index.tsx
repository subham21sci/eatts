import { Link, router } from '@inertiajs/react';
import { Lock, Plus, Search, ShieldCheck } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly } from '@/lib/datetime';
import type { Paginated, RoleListItem } from '@/types';

interface RolesIndexProps {
    roles: Paginated<RoleListItem>;
    filters: {
        search: string;
        status: string;
    };
    canCreate: boolean;
}

export default function RolesIndex({ roles, filters, canCreate }: RolesIndexProps) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/access-control/roles',
            { search, status },
            { preserveState: true, replace: true },
        );
    };

    const handleReset = () => {
        setSearch('');
        setStatus('');
        router.get('/access-control/roles', {}, { replace: true });
    };

    return (
        <AppLayout title="Roles">
            <div className="space-y-5">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p className="text-sm text-slate-500">
                            Showing {roles.from ?? 0}–{roles.to ?? 0} of {roles.total} roles.
                        </p>
                    </div>
                    {canCreate && (
                        <Link href="/access-control/roles/create">
                            <Button>
                                <Plus className="h-4 w-4" />
                                Create Role
                            </Button>
                        </Link>
                    )}
                </div>

                <Card className="p-4">
                    <form
                        onSubmit={handleFilter}
                        className="grid grid-cols-1 gap-3 md:grid-cols-12"
                    >
                        <div className="relative md:col-span-6">
                            <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                            <Input
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Search display name, technical name, or description..."
                                className="pl-9"
                            />
                        </div>
                        <div className="md:col-span-3">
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
                                    <th className="px-4 py-3">Role</th>
                                    <th className="px-4 py-3">Description</th>
                                    <th className="px-4 py-3 text-center">Permissions</th>
                                    <th className="px-4 py-3 text-center">Users</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3">Created</th>
                                    <th className="px-4 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {roles.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-12 text-center text-sm text-slate-500"
                                        >
                                            No roles match the current filters.
                                        </td>
                                    </tr>
                                ) : (
                                    roles.data.map((role) => (
                                        <tr key={role.id} className="hover:bg-slate-50/70">
                                            <td className="px-4 py-3">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Link
                                                        href={`/access-control/roles/${role.id}`}
                                                        className="font-medium text-slate-900 hover:text-indigo-600"
                                                    >
                                                        {role.display_name}
                                                    </Link>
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
                                                </div>
                                                <p className="mt-0.5 font-mono text-xs text-slate-500">
                                                    {role.name}
                                                </p>
                                            </td>
                                            <td className="max-w-xs px-4 py-3 text-slate-600">
                                                <p className="line-clamp-2 text-xs">
                                                    {role.description || '—'}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 text-center font-medium tabular-nums text-slate-700">
                                                {role.permissions_count}
                                            </td>
                                            <td className="px-4 py-3 text-center font-medium tabular-nums text-slate-700">
                                                {role.users_count}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge tone={role.is_active ? 'success' : 'danger'}>
                                                    {role.is_active ? 'Active' : 'Inactive'}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap text-xs text-slate-500">
                                                {role.created_at
                                                    ? formatDateOnly(role.created_at.slice(0, 10))
                                                    : '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right whitespace-nowrap">
                                                <div className="inline-flex items-center gap-2">
                                                    <Link
                                                        href={`/access-control/roles/${role.id}`}
                                                        className="text-xs font-medium text-indigo-600 hover:text-indigo-500"
                                                    >
                                                        View
                                                    </Link>
                                                    {role.can_edit && (
                                                        <Link
                                                            href={`/access-control/roles/${role.id}/edit`}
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

                    {roles.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-4 py-3">
                            <p className="text-xs text-slate-500">
                                Page {roles.current_page} of {roles.last_page}
                            </p>
                            <div className="flex flex-wrap gap-1">
                                {roles.links.map((link, index) => (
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
