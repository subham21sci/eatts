import { router, usePage } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime, formatDuration } from '@/lib/datetime';
import type {
    ManagerOption,
    Paginated,
    SharedProps,
    TaskTimeSessionItem,
    TaskTimeSummaryItem,
} from '@/types';

interface TimeHistoryProps {
    sessions: Paginated<TaskTimeSessionItem>;
    taskSummaries: TaskTimeSummaryItem[];
    employees: ManagerOption[];
    projects: ManagerOption[];
    tasks: ManagerOption[];
    filters: {
        employee_id: string;
        project_id: string;
        task_id: string;
        from: string;
        to: string;
    };
}

export default function TimeHistory({
    sessions,
    taskSummaries,
    employees,
    projects,
    tasks,
    filters,
}: TimeHistoryProps) {
    const { props } = usePage<SharedProps>();
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const [employeeId, setEmployeeId] = useState(filters.employee_id);
    const [projectId, setProjectId] = useState(filters.project_id);
    const [taskId, setTaskId] = useState(filters.task_id);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/time-tracking/history',
            { employee_id: employeeId, project_id: projectId, task_id: taskId, from, to },
            { preserveState: true, replace: true },
        );
    };

    const handleReset = () => {
        setEmployeeId('');
        setProjectId('');
        setTaskId('');
        setFrom('');
        setTo('');
        router.get('/time-tracking/history', {}, { replace: true });
    };

    return (
        <AppLayout title="Time History">
            <div className="space-y-6">
                <Card className="p-4">
                    <form
                        onSubmit={handleFilter}
                        className="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-end"
                    >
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
                                <option value="">All employees</option>
                                {employees.map((emp) => (
                                    <option key={emp.id} value={emp.id}>
                                        {emp.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="md:col-span-3">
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
                        <div className="md:col-span-2">
                            <Label htmlFor="task_id" className="text-xs">
                                Task
                            </Label>
                            <select
                                id="task_id"
                                value={taskId}
                                onChange={(e) => setTaskId(e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-700"
                            >
                                <option value="">All tasks</option>
                                {tasks.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.label}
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
                        <div className="flex gap-2 md:col-span-12 md:justify-end">
                            <Button type="submit" size="sm">
                                Apply Filters
                            </Button>
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                onClick={handleReset}
                            >
                                Reset
                            </Button>
                        </div>
                    </form>
                </Card>

                {taskSummaries.length > 0 && (
                    <Card className="overflow-hidden">
                        <div className="border-b border-slate-200 px-5 py-3.5">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Task-Level Totals (Finalized Sessions)
                            </h3>
                        </div>
                        <div className="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 lg:grid-cols-3">
                            {taskSummaries.map((item) => (
                                <div
                                    key={item.task_id}
                                    className="rounded-lg border border-slate-200 bg-slate-50/70 p-3"
                                >
                                    <p className="font-mono text-[11px] text-slate-500">
                                        {item.project_code}
                                    </p>
                                    <p className="truncate text-sm font-medium text-slate-900">
                                        {item.task_title}
                                    </p>
                                    <div className="mt-2 flex items-center justify-between text-xs">
                                        <span className="text-slate-500">
                                            {item.session_count} session(s)
                                        </span>
                                        <span className="font-mono font-semibold text-indigo-700">
                                            {formatDuration(item.finalized_seconds)}
                                        </span>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </Card>
                )}

                <Card className="overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead className="bg-slate-50 text-xs font-medium uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Date</th>
                                    <th className="px-4 py-3">Employee</th>
                                    <th className="px-4 py-3">Project / Task</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3">Start (IST)</th>
                                    <th className="px-4 py-3">End (IST)</th>
                                    <th className="px-4 py-3 text-right">Duration</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {sessions.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-10 text-center text-sm text-slate-500"
                                        >
                                            No tracked sessions match the current filters.
                                        </td>
                                    </tr>
                                ) : (
                                    sessions.data.map((session) => (
                                        <tr key={session.id} className="hover:bg-slate-50/70">
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-700">
                                                {formatDateOnly(session.work_date)}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="font-medium text-slate-900">
                                                    {session.employee?.name}
                                                </div>
                                                <div className="font-mono text-xs text-slate-500">
                                                    {session.employee?.employee_code}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="font-medium text-slate-900">
                                                    {session.task.title}
                                                </div>
                                                <div className="font-mono text-xs text-slate-500">
                                                    {session.project.code}
                                                </div>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge
                                                    tone={
                                                        session.status === 'running'
                                                            ? 'success'
                                                            : session.status === 'paused'
                                                              ? 'warning'
                                                              : 'neutral'
                                                    }
                                                >
                                                    <span className="capitalize">
                                                        {session.status}
                                                    </span>
                                                </Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {formatDateTime(
                                                    session.started_at,
                                                    displayTimezone,
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {session.ended_at
                                                    ? formatDateTime(
                                                          session.ended_at,
                                                          displayTimezone,
                                                      )
                                                    : 'Active'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-right font-mono text-xs font-medium text-slate-900">
                                                {formatDuration(session.duration_seconds)}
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
