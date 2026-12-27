import { router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { Label } from '@/components/Label';
import { ReportTabs } from '@/components/ReportTabs';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDuration } from '@/lib/datetime';
import type { ManagerOption } from '@/types';

interface EmployeeTimeRow {
    employee_code: string;
    employee_name: string;
    work_date: string;
    project_code: string;
    project_name: string;
    task_title: string;
    sessions_count: number;
    total_seconds: number;
}

interface TaskTimeRow {
    task_id: number;
    project_code: string;
    task_title: string;
    assignees: string[];
    estimated_hours: number | null;
    actual_seconds: number;
    actual_hours: number;
    remaining_hours: number | null;
}

interface SummaryRow {
    employee_name: string;
    employee_code: string;
    period: string;
    tasks_count: number;
    total_seconds: number;
}

interface TimeTrackingReportProps {
    employeeRows: EmployeeTimeRow[];
    taskRows: TaskTimeRow[];
    dailySummary: SummaryRow[];
    weeklySummary: SummaryRow[];
    employees: ManagerOption[];
    projects: ManagerOption[];
    filters: {
        from: string;
        to: string;
        employee_id: string;
        project_id: string;
    };
    canExport: boolean;
}

export default function TimeTrackingReport({
    employeeRows,
    taskRows,
    dailySummary,
    weeklySummary,
    employees,
    projects,
    filters,
    canExport,
}: TimeTrackingReportProps) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [employeeId, setEmployeeId] = useState(filters.employee_id);
    const [projectId, setProjectId] = useState(filters.project_id);

    const queryString = new URLSearchParams(
        Object.entries({ from, to, employee_id: employeeId, project_id: projectId }).filter(
            ([, v]) => v !== '',
        ),
    ).toString();

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/reports/time-tracking',
            { from, to, employee_id: employeeId, project_id: projectId },
            { preserveState: true, replace: true },
        );
    };

    return (
        <AppLayout title="Task Time Reports">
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
                            <Label htmlFor="project_id" className="text-xs">
                                Project
                            </Label>
                            <select
                                id="project_id"
                                value={projectId}
                                onChange={(e) => setProjectId(e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-700"
                            >
                                <option value="">All projects</option>
                                {projects.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.label}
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
                                    href={`/reports/time-tracking/export${queryString ? `?${queryString}` : ''}`}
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

                <Card className="overflow-hidden">
                    <div className="border-b border-slate-200 px-5 py-3.5">
                        <h3 className="text-sm font-semibold text-slate-900">
                            Task Time Report (Estimated vs Actual)
                        </h3>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead className="bg-slate-50 text-xs font-medium uppercase text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Task</th>
                                    <th className="px-4 py-3">Assignees</th>
                                    <th className="px-4 py-3 text-right">Est. Hrs</th>
                                    <th className="px-4 py-3 text-right">Actual Hrs</th>
                                    <th className="px-4 py-3 text-right">Remaining</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {taskRows.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="px-4 py-8 text-center text-xs text-slate-500"
                                        >
                                            No finalized task time sessions found.
                                        </td>
                                    </tr>
                                ) : (
                                    taskRows.map((row) => (
                                        <tr key={row.task_id}>
                                            <td className="px-4 py-3">
                                                <div className="font-medium text-slate-900">
                                                    {row.task_title}
                                                </div>
                                                <div className="font-mono text-xs text-slate-500">
                                                    {row.project_code}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-xs text-slate-600">
                                                {row.assignees.join(', ') || '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right font-mono text-xs text-slate-600">
                                                {row.estimated_hours ?? '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right font-mono text-xs font-medium text-slate-900">
                                                {row.actual_hours.toFixed(2)} (
                                                {formatDuration(row.actual_seconds)})
                                            </td>
                                            <td className="px-4 py-3 text-right font-mono text-xs text-slate-700">
                                                {row.remaining_hours !== null
                                                    ? row.remaining_hours.toFixed(2)
                                                    : '—'}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </Card>

                <Card className="overflow-hidden">
                    <div className="border-b border-slate-200 px-5 py-3.5">
                        <h3 className="text-sm font-semibold text-slate-900">
                            Employee Time Report
                        </h3>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead className="bg-slate-50 text-xs font-medium uppercase text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Employee</th>
                                    <th className="px-4 py-3">Date</th>
                                    <th className="px-4 py-3">Project / Task</th>
                                    <th className="px-4 py-3 text-right">Sessions</th>
                                    <th className="px-4 py-3 text-right">Total Tracked</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {employeeRows.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="px-4 py-8 text-center text-xs text-slate-500"
                                        >
                                            No entries match the current filters.
                                        </td>
                                    </tr>
                                ) : (
                                    employeeRows.map((row, idx) => (
                                        <tr key={idx}>
                                            <td className="px-4 py-3 text-xs">
                                                <div className="font-medium text-slate-900">
                                                    {row.employee_name}
                                                </div>
                                                <div className="font-mono text-slate-500">
                                                    {row.employee_code}
                                                </div>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {formatDateOnly(row.work_date)}
                                            </td>
                                            <td className="px-4 py-3 text-xs">
                                                <span className="font-mono text-slate-500">
                                                    {row.project_code}
                                                </span>{' '}
                                                &middot; {row.task_title}
                                            </td>
                                            <td className="px-4 py-3 text-right text-xs text-slate-600">
                                                {row.sessions_count}
                                            </td>
                                            <td className="px-4 py-3 text-right font-mono text-xs font-semibold text-indigo-700">
                                                {formatDuration(row.total_seconds)}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </Card>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    {[
                        ['Daily Time Summary', dailySummary],
                        ['Weekly Time Summary', weeklySummary],
                    ].map(([title, list]) => (
                        <Card key={title as string} className="p-5">
                            <h3 className="mb-3 text-sm font-semibold text-slate-900">
                                {title as string}
                            </h3>
                            <ul className="divide-y divide-slate-100 text-xs">
                                {(list as SummaryRow[]).length === 0 ? (
                                    <li className="py-3 text-slate-500">No data.</li>
                                ) : (
                                    (list as SummaryRow[]).map((item, idx) => (
                                        <li
                                            key={idx}
                                            className="flex items-center justify-between py-2"
                                        >
                                            <div>
                                                <span className="font-medium text-slate-900">
                                                    {item.employee_name}
                                                </span>{' '}
                                                &middot; {item.period} ({item.tasks_count} task(s))
                                            </div>
                                            <span className="font-mono font-semibold text-slate-900">
                                                {formatDuration(item.total_seconds)}
                                            </span>
                                        </li>
                                    ))
                                )}
                            </ul>
                        </Card>
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}
