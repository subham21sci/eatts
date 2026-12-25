import { Link, router } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { AppLayout } from '@/layouts/AppLayout';
import type { EmployeeListItem, Paginated } from '@/types';

interface EmployeesIndexProps {
    employees: Paginated<EmployeeListItem>;
    filters: {
        search: string;
        status: string;
        work_mode: string;
    };
    canCreate: boolean;
}

export default function EmployeesIndex({
    employees,
    filters,
    canCreate,
}: EmployeesIndexProps) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [workMode, setWorkMode] = useState(filters.work_mode);

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/employees',
            { search, status, work_mode: workMode },
            { preserveState: true, replace: true },
        );
    };

    const handleReset = () => {
        setSearch('');
        setStatus('');
        setWorkMode('');
        router.get('/employees', {}, { replace: true });
    };

    return (
        <AppLayout title="Employees">
            <div className="space-y-5">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p className="text-sm text-slate-500">
                            Showing {employees.from ?? 0}–{employees.to ?? 0} of {employees.total}{' '}
                            employee records.
                        </p>
                    </div>
                    {canCreate && (
                        <Link href="/employees/create">
                            <Button>
                                <Plus className="h-4 w-4" />
                                Add Employee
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
                                placeholder="Search name, email, code, or title..."
                                className="pl-9"
                            />
                        </div>
                        <div className="md:col-span-2">
                            <select
                                value={status}
                                onChange={(event) => setStatus(event.target.value)}
                                className="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                <option value="">All statuses</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        <div className="md:col-span-2">
                            <select
                                value={workMode}
                                onChange={(event) => setWorkMode(event.target.value)}
                                className="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                <option value="">All modes</option>
                                <option value="office">Office</option>
                                <option value="remote">Remote</option>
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
                            <thead className="bg-slate-50 text-xs font-medium uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Code</th>
                                    <th className="px-4 py-3">Employee</th>
                                    <th className="px-4 py-3">Role</th>
                                    <th className="px-4 py-3">Department</th>
                                    <th className="px-4 py-3">Manager</th>
                                    <th className="px-4 py-3">Work Mode</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {employees.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={8}
                                            className="px-4 py-10 text-center text-sm text-slate-500"
                                        >
                                            No employees match the current filters.
                                        </td>
                                    </tr>
                                ) : (
                                    employees.data.map((employee) => (
                                        <tr key={employee.id} className="hover:bg-slate-50/70">
                                            <td className="whitespace-nowrap px-4 py-3 font-mono text-xs font-medium text-slate-700">
                                                {employee.employee_code}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="font-medium text-slate-900">
                                                    {employee.name}
                                                </div>
                                                <div className="text-xs text-slate-500">
                                                    {employee.email}
                                                </div>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 capitalize text-slate-700">
                                                {employee.role ?? '—'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-slate-600">
                                                {employee.department ?? '—'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-slate-600">
                                                {employee.manager ?? '—'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge
                                                    tone={
                                                        employee.default_work_mode === 'remote'
                                                            ? 'info'
                                                            : 'neutral'
                                                    }
                                                >
                                                    <span className="capitalize">
                                                        {employee.default_work_mode}
                                                    </span>
                                                </Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge tone={employee.is_active ? 'success' : 'danger'}>
                                                    {employee.is_active ? 'Active' : 'Inactive'}
                                                </Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-right">
                                                <Link
                                                    href={`/employees/${employee.id}`}
                                                    className="text-xs font-medium text-indigo-600 hover:text-indigo-500"
                                                >
                                                    View
                                                </Link>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {employees.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-end gap-1 border-t border-slate-200 px-4 py-3">
                            {employees.links.map((link, index) => (
                                <Link
                                    key={`${link.label}-${index}`}
                                    href={link.url ?? '#'}
                                    preserveScroll
                                    className={`rounded-md px-3 py-1.5 text-xs font-medium ${
                                        link.active
                                            ? 'bg-indigo-600 text-white'
                                            : link.url
                                              ? 'text-slate-600 hover:bg-slate-100'
                                              : 'pointer-events-none text-slate-300'
                                    }`}
                                >
                                    {link.label
                                        .replace('&laquo; Previous', 'Previous')
                                        .replace('Next &raquo;', 'Next')}
                                </Link>
                            ))}
                        </div>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
