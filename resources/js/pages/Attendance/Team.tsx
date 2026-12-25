import { Link, router, usePage } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime, formatDuration } from '@/lib/datetime';
import type { ManagerOption, Paginated, SharedProps, TeamAttendanceItem } from '@/types';

interface TeamAttendanceProps {
    sessions: Paginated<TeamAttendanceItem>;
    employees: ManagerOption[];
    filters: {
        employee_id: string;
        from: string;
        to: string;
        status: string;
    };
}

export default function TeamAttendance({ sessions, employees, filters }: TeamAttendanceProps) {
    const { props } = usePage<SharedProps>();
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const [employeeId, setEmployeeId] = useState(filters.employee_id);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [status, setStatus] = useState(filters.status);

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/attendance/team',
            { employee_id: employeeId, from, to, status },
            { preserveState: true, replace: true },
        );
    };

    const handleReset = () => {
        setEmployeeId('');
        setFrom('');
        setTo('');
        setStatus('');
        router.get('/attendance/team', {}, { replace: true });
    };

    return (
        <AppLayout title="Team Attendance">
            <div className="space-y-5">
                <Card className="p-4">
                    <form
                        onSubmit={handleFilter}
                        className="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-end"
                    >
                        <div className="md:col-span-4">
                            <Label htmlFor="employee_id" className="text-xs">
                                Employee
                            </Label>
                            <select
                                id="employee_id"
                                value={employeeId}
                                onChange={(event) => setEmployeeId(event.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                <option value="">All visible employees</option>
                                {employees.map((employee) => (
                                    <option key={employee.id} value={employee.id}>
                                        {employee.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="md:col-span-2">
                            <Label htmlFor="from" className="text-xs">
                                From
                            </Label>
                            <Input
                                id="from"
                                type="date"
                                value={from}
                                onChange={(event) => setFrom(event.target.value)}
                                className="mt-1"
                            />
                        </div>
                        <div className="md:col-span-2">
                            <Label htmlFor="to" className="text-xs">
                                To
                            </Label>
                            <Input
                                id="to"
                                type="date"
                                value={to}
                                onChange={(event) => setTo(event.target.value)}
                                className="mt-1"
                            />
                        </div>
                        <div className="md:col-span-2">
                            <Label htmlFor="status" className="text-xs">
                                Status
                            </Label>
                            <select
                                id="status"
                                value={status}
                                onChange={(event) => setStatus(event.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                <option value="">All</option>
                                <option value="clocked_in">Clocked In</option>
                                <option value="on_break">On Break</option>
                                <option value="clocked_out">Clocked Out</option>
                            </select>
                        </div>
                        <div className="flex gap-2 md:col-span-2">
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
                                    <th className="px-4 py-3">Employee</th>
                                    <th className="px-4 py-3">Work Date</th>
                                    <th className="px-4 py-3">Mode</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3">Clock In (IST)</th>
                                    <th className="px-4 py-3">Clock Out (IST)</th>
                                    <th className="px-4 py-3">Net Work</th>
                                    <th className="px-4 py-3 text-right">Details</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {sessions.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={8}
                                            className="px-4 py-10 text-center text-sm text-slate-500"
                                        >
                                            No attendance records match the current filters.
                                        </td>
                                    </tr>
                                ) : (
                                    sessions.data.map((session) => (
                                        <tr key={session.id} className="hover:bg-slate-50/70">
                                            <td className="px-4 py-3">
                                                <div className="font-medium text-slate-900">
                                                    {session.employee_name}
                                                </div>
                                                <div className="font-mono text-xs text-slate-500">
                                                    {session.employee_code}
                                                </div>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-700">
                                                {formatDateOnly(session.work_date)}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge
                                                    tone={
                                                        session.work_mode === 'remote'
                                                            ? 'info'
                                                            : 'neutral'
                                                    }
                                                >
                                                    <span className="capitalize">
                                                        {session.work_mode}
                                                    </span>
                                                </Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge
                                                    tone={
                                                        session.status === 'clocked_in'
                                                            ? 'success'
                                                            : session.status === 'on_break'
                                                              ? 'warning'
                                                              : 'neutral'
                                                    }
                                                >
                                                    <span className="capitalize">
                                                        {session.status.replace('_', ' ')}
                                                    </span>
                                                </Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {formatDateTime(
                                                    session.clocked_in_at,
                                                    displayTimezone,
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {session.clocked_out_at
                                                    ? formatDateTime(
                                                          session.clocked_out_at,
                                                          displayTimezone,
                                                      )
                                                    : '—'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 font-mono text-xs font-medium text-slate-900">
                                                {session.clocked_out_at
                                                    ? formatDuration(session.net_work_seconds)
                                                    : 'In progress'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-right">
                                                <Link
                                                    href={`/attendance/${session.id}`}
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

                    {sessions.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-end gap-1 border-t border-slate-200 px-4 py-3">
                            {sessions.links.map((link, index) => (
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
