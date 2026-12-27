import { router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { Label } from '@/components/Label';
import { ReportTabs } from '@/components/ReportTabs';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime, formatDuration } from '@/lib/datetime';
import type { ManagerOption, Paginated, SharedProps } from '@/types';

interface AttendanceRow {
    id: number;
    employee_code: string;
    employee_name: string;
    department_name: string | null;
    work_date: string;
    work_mode: string;
    status: string;
    clocked_in_at: string;
    clocked_out_at: string | null;
    gross_seconds: number;
    total_break_seconds: number;
    net_work_seconds: number;
    correction_status: string;
}

interface SummaryItem {
    period: string;
    sessions: number;
    net_seconds: number;
    break_seconds: number;
}

interface AttendanceReportProps {
    rows: Paginated<AttendanceRow>;
    summaries: {
        daily: SummaryItem[];
        weekly: SummaryItem[];
        monthly: SummaryItem[];
    };
    employees: ManagerOption[];
    departments: ManagerOption[];
    filters: {
        from: string;
        to: string;
        employee_id: string;
        department_id: string;
    };
    canExport: boolean;
}

export default function AttendanceReport({
    rows,
    summaries,
    employees,
    departments,
    filters,
    canExport,
}: AttendanceReportProps) {
    const { props } = usePage<SharedProps>();
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [employeeId, setEmployeeId] = useState(filters.employee_id);
    const [departmentId, setDepartmentId] = useState(filters.department_id);
    const [summaryTab, setSummaryTab] = useState<'daily' | 'weekly' | 'monthly'>('daily');

    const queryString = new URLSearchParams(
        Object.entries({ from, to, employee_id: employeeId, department_id: departmentId }).filter(
            ([, v]) => v !== '',
        ),
    ).toString();

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/reports/attendance',
            { from, to, employee_id: employeeId, department_id: departmentId },
            { preserveState: true, replace: true },
        );
    };

    return (
        <AppLayout title="Attendance Reports">
            <ReportTabs />

            <div className="space-y-6">
                <Card className="p-4">
                    <form
                        onSubmit={handleFilter}
                        className="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-end"
                    >
                        <div className="md:col-span-2">
                            <Label htmlFor="from" className="text-xs">
                                From
                            </Label>
                            <Input
                                id="from"
                                type="date"
                                value={from}
                                onChange={(e) => setFrom(e.target.value)}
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
                                onChange={(e) => setTo(e.target.value)}
                                className="mt-1"
                            />
                        </div>
                        <div className="md:col-span-3">
                            <Label htmlFor="employee_id" className="text-xs">
                                Employee
                            </Label>
                            <select
                                id="employee_id"
                                value={employeeId}
                                onChange={(e) => setEmployeeId(e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-700"
                            >
                                <option value="">All visible employees</option>
                                {employees.map((e) => (
                                    <option key={e.id} value={e.id}>
                                        {e.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="md:col-span-2">
                            <Label htmlFor="department_id" className="text-xs">
                                Department
                            </Label>
                            <select
                                id="department_id"
                                value={departmentId}
                                onChange={(e) => setDepartmentId(e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-700"
                            >
                                <option value="">All departments</option>
                                {departments.map((d) => (
                                    <option key={d.id} value={d.id}>
                                        {d.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="flex gap-2 md:col-span-3">
                            <Button type="submit" size="sm" className="flex-1">
                                Apply
                            </Button>
                            {canExport && (
                                <a
                                    href={`/reports/attendance/export${queryString ? `?${queryString}` : ''}`}
                                >
                                    <Button type="button" size="sm" variant="secondary">
                                        <Download className="h-3.5 w-3.5" />
                                        CSV
                                    </Button>
                                </a>
                            )}
                        </div>
                    </form>
                </Card>

                <Card className="p-5">
                    <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h3 className="text-sm font-semibold text-slate-900">
                            Period Summaries
                        </h3>
                        <div className="flex gap-1.5">
                            {(['daily', 'weekly', 'monthly'] as const).map((tab) => (
                                <Button
                                    key={tab}
                                    size="sm"
                                    variant={summaryTab === tab ? 'primary' : 'secondary'}
                                    onClick={() => setSummaryTab(tab)}
                                >
                                    <span className="capitalize">{tab}</span>
                                </Button>
                            ))}
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {summaries[summaryTab].length === 0 ? (
                            <p className="col-span-full text-xs text-slate-500">
                                No attendance data for the selected range.
                            </p>
                        ) : (
                            summaries[summaryTab].map((item) => (
                                <div
                                    key={item.period}
                                    className="rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs"
                                >
                                    <p className="font-semibold text-slate-900">{item.period}</p>
                                    <p className="mt-1 text-slate-500">
                                        {item.sessions} session(s)
                                    </p>
                                    <p className="mt-1 font-mono font-semibold text-indigo-700">
                                        Net: {formatDuration(item.net_seconds)}
                                    </p>
                                    <p className="font-mono text-slate-500">
                                        Break: {formatDuration(item.break_seconds)}
                                    </p>
                                </div>
                            ))
                        )}
                    </div>
                    <p className="mt-3 text-[11px] text-slate-400">
                        Late arrival and early departure metrics are intentionally omitted until
                        explicit work schedules and attendance policies are configured.
                    </p>
                </Card>

                <Card className="overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead className="bg-slate-50 text-xs font-medium uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Employee</th>
                                    <th className="px-4 py-3">Date</th>
                                    <th className="px-4 py-3">Mode</th>
                                    <th className="px-4 py-3">In (IST)</th>
                                    <th className="px-4 py-3">Out (IST)</th>
                                    <th className="px-4 py-3">Total</th>
                                    <th className="px-4 py-3">Break</th>
                                    <th className="px-4 py-3">Net</th>
                                    <th className="px-4 py-3">Correction</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {rows.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={9}
                                            className="px-4 py-10 text-center text-sm text-slate-500"
                                        >
                                            No attendance rows match the filters.
                                        </td>
                                    </tr>
                                ) : (
                                    rows.data.map((row) => (
                                        <tr key={row.id} className="hover:bg-slate-50/70">
                                            <td className="px-4 py-3">
                                                <div className="font-medium text-slate-900">
                                                    {row.employee_name}
                                                </div>
                                                <div className="text-xs text-slate-500">
                                                    {row.department_name ?? row.employee_code}
                                                </div>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-700">
                                                {formatDateOnly(row.work_date)}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs capitalize text-slate-600">
                                                {row.work_mode}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {formatDateTime(row.clocked_in_at, displayTimezone)}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {row.clocked_out_at
                                                    ? formatDateTime(
                                                          row.clocked_out_at,
                                                          displayTimezone,
                                                      )
                                                    : 'Active'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-600">
                                                {formatDuration(row.gross_seconds)}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-600">
                                                {formatDuration(row.total_break_seconds)}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold text-slate-900">
                                                {formatDuration(row.net_work_seconds)}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge
                                                    tone={
                                                        row.correction_status === 'approved'
                                                            ? 'success'
                                                            : row.correction_status === 'pending'
                                                              ? 'warning'
                                                              : row.correction_status === 'rejected'
                                                                ? 'danger'
                                                                : 'neutral'
                                                    }
                                                >
                                                    <span className="capitalize">
                                                        {row.correction_status}
                                                    </span>
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </Card>
            </div>
        </AppLayout>
    );
}
