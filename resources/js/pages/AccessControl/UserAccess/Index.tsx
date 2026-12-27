import { Link, router } from '@inertiajs/react';
import { Search, ShieldCheck } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { AppLayout } from '@/layouts/AppLayout';
import type { Paginated, SelectOption, UserAccessListItem } from '@/types';

interface UserAccessIndexProps {
    users: Paginated<UserAccessListItem>;
    roleOptions: SelectOption[];
    filters: {
        search: string;
        role: string;
        status: string;
    };
}

export default function UserAccessIndex({
    users,
    roleOptions,
    filters,
}: UserAccessIndexProps) {
    const [search, setSearch] = useState(filters.search);
    const [role, setRole] = useState(filters.role);
    const [status, setStatus] = useState(filters.status);

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/access-control/users',
            { search, role, status },
            { preserveState: true, replace: true },
        );
    };

    const handleReset = () => {
        setSearch('');
        setRole('');
        setStatus('');
        router.get('/access-control/users', {}, { replace: true });
    };

    return (
        <AppLayout title="User Access">
            <div className="space-y-5">
                <div>
                    <p className="text-sm text-slate-500">
                        Showing {users.from ?? 0}–{users.to ?? 0} of {users.total} user accounts.
                    </p>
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
                                placeholder="Search name, email, or employee code..."
                                className="pl-9"
                            />
                        </div>
                        <div className="md:col-span-2">
                            <select
                                value={role}
                                onChange={(event) => setRole(event.target.value)}
                                aria-label="Filter by role"
                                className="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                <option value="">All roles</option>
                                {roleOptions.map((option) => (
                                    <option key={option.value} value={option.value}>
                                        {option.label}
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
                                    <th className="px-4 py-3">User</th>
                                    <th className="px-4 py-3">Assigned Roles</th>
                                    <th className="px-4 py-3 text-center">Direct Perms</th>
                                    <th className="px-4 py-3 text-center">Effective Perms</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {users.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-4 py-12 text-center text-sm text-slate-500"
                                        >
                                            No user accounts match the current filters.
                                        </td>
                                    </tr>
                                ) : (
                                    users.data.map((user) => (
                                        <tr key={user.id} className="hover:bg-slate-50/70">
                                            <td className="px-4 py-3">
                                                <Link
                                                    href={`/access-control/users/${user.id}`}
                                                    className="font-medium text-slate-900 hover:text-indigo-600"
                                                >
                                                    {user.name}
                                                </Link>
                                                <p className="text-xs text-slate-500">
                                                    {user.email}
                                                    {user.employee_code
                                                        ? ` · ${user.employee_code}`
                                                        : ''}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex flex-wrap gap-1.5">
                                                    {user.roles.length === 0 ? (
                                                        <span className="text-xs text-slate-400">
                                                            None
                                                        </span>
                                                    ) : (
                                                        user.roles.map((r) => (
                                                            <Badge
                                                                key={r.id}
                                                                tone={
                                                                    !r.is_active
                                                                        ? 'warning'
                                                                        : r.is_super_admin
                                                                          ? 'info'
                                                                          : 'neutral'
                                                                }
                                                            >
                                                                {r.is_super_admin && (
                                                                    <ShieldCheck className="mr-1 h-3 w-3" />
                                                                )}
                                                                {r.display_name}
                                                                {!r.is_active ? ' (inactive)' : ''}
                                                            </Badge>
                                                        ))
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-center font-medium tabular-nums text-slate-700">
                                                {user.direct_permissions_count}
                                            </td>
                                            <td className="px-4 py-3 text-center font-medium tabular-nums text-slate-700">
                                                {user.effective_permissions_count}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge tone={user.is_active ? 'success' : 'danger'}>
                                                    {user.is_active ? 'Active' : 'Inactive'}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-right whitespace-nowrap">
                                                <Link
                                                    href={`/access-control/users/${user.id}`}
                                                    className="text-xs font-medium text-indigo-600 hover:text-indigo-500"
                                                >
                                                    Manage Access
                                                </Link>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {users.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-4 py-3">
                            <p className="text-xs text-slate-500">
                                Page {users.current_page} of {users.last_page}
                            </p>
                            <div className="flex flex-wrap gap-1">
                                {users.links.map((link, index) => (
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
