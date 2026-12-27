import { router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { Label } from '@/components/Label';
import { ReportTabs } from '@/components/ReportTabs';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDuration } from '@/lib/datetime';
import type { ManagerOption } from '@/types';

interface ReconciliationRow {
    employee_id: number;
    employee_code: string;
    employee_name: string;
    work_date: string;
    net_attendance_seconds: number;
    tracked_task_seconds: number;
    untracked_seconds: number;
    exceeds_attendance: boolean;
    has_overlap: boolean;
}

interface ReconciliationReportProps {
    rows: ReconciliationRow[];
    employees: ManagerOption[];
    filters: { from: string; to: string; employee_id: string };
    canExport: boolean;
}

function formatSignedDuration(seconds: number): string {
    const sign = seconds < 0 ? '-' : '';
    return `${sign}${formatDuration(Math.abs(seconds))}`;
}

export default function ReconciliationReport({
    rows,
    employees,
    filters,
    canExport,
}: ReconciliationReportProps) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [employeeId, setEmployeeId] = useState(filters.employee_id);

    const queryString = new URLSearchParams(
        Object.entries({ from, to, employee_id: employeeId }).filter(([, v]) => v !== ''),
    ).toString();

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/reports/reconciliation',
            { from, to, employee_id: employeeId },
            { preserveState: true, replace: true },
        );
    };

    return (
        <AppLayout title="Time Reconciliation">
            <ReportTabs />

            <div className="space-y-5">
                <Card className="border-indigo-200 bg-indigo-50/50 p-4 text-xs text-slate-700">
                    <strong>Reconciliation metric (not a productivity score):</strong> Untracked
                    time equals <em>net attendance</em> minus <em>finalized task-tracked time</em>.
                    Meetings, discussions, training, and admin activities may legitimately fall in
                    untracked time. Negative values are preserved and flagged whenever task time
                    exceeds net attendance.
                </Card>

                <Card className="p-4">
                    <form
                        onSubmit={handleFilter}
                        className="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-end"
                    >
                        <div className="md:col-span-3">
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
                        <div className="md:col-span-3">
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
                        <div className="flex gap-2 md:col-span-3">
                            <Button type="submit" size="sm" className="flex-1">
                                Apply
                            </Button>
                            {canExport && (
                                <a
                                    href={`/reports/reconciliation/export${queryString ? `?${queryString}` : ''}`}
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
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead className="bg-slate-50 text-xs font-medium uppercase text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Employee</th>
                                    <th className="px-4 py-3">Work Date</th>
                                    <th className="px-4 py-3 text-right">Net Attendance</th>
                                    <th className="px-4 py-3 text-right">Task Tracked</th>
                                    <th className="px-4 py-3 text-right">Untracked (Signed)</th>
                                    <th className="px-4 py-3">Flags</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {rows.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-4 py-10 text-center text-sm text-slate-500"
                                        >
                                            No reconciliation records found.
                                        </td>
                                    </tr>
                                ) : (
                                    rows.map((row) => (
                                        <tr
                                            key={`${row.employee_id}-${row.work_date}`}
                                            className="hover:bg-slate-50/70"
                                        >
                                            <td className="px-4 py-3">
                                                <div className="font-medium text-slate-900">
                                                    {row.employee_name}
                                                </div>
                                                <div className="font-mono text-xs text-slate-500">
                                                    {row.employee_code}
                                                </div>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-700">
                                                {formatDateOnly(row.work_date)}
                                            </td>
                                            <td className="px-4 py-3 text-right font-mono text-xs text-slate-700">
                                                {formatDuration(row.net_attendance_seconds)}
                                            </td>
                                            <td className="px-4 py-3 text-right font-mono text-xs text-indigo-700">
                                                {formatDuration(row.tracked_task_seconds)}
                                            </td>
                                            <td
                                                className={`px-4 py-3 text-right font-mono text-xs font-semibold ${
                                                    row.exceeds_attendance
                                                        ? 'text-rose-700'
                                                        : 'text-slate-900'
                                                }`}
                                            >
                                                {formatSignedDuration(row.untracked_seconds)}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex flex-wrap gap-1.5">
                                                    {row.exceeds_attendance && (
                                                        <Badge tone="danger">
                                                            Tracked exceeds attendance
                                                        </Badge>
                                                    )}
                                                    {row.has_overlap && (
                                                        <Badge tone="warning">
                                                            Overlap detected
                                                        </Badge>
                                                    )}
                                                    {!row.exceeds_attendance && !row.has_overlap && (
                                                        <Badge tone="neutral">Reconciled</Badge>
                                                    )}
                                                </div>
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
