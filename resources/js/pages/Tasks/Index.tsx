import { Link, router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly } from '@/lib/datetime';
import type {
    ManagerOption,
    Paginated,
    SelectOption,
    TaskListItem,
    TaskPriority,
    TaskStatus,
} from '@/types';

type TaskView = 'active' | 'completed' | 'cancelled' | 'all';

interface TasksIndexProps {
    tasks: Paginated<TaskListItem>;
    projects: ManagerOption[];
    viewCounts: Record<TaskView, number>;
    filters: {
        view: TaskView;
        status: string;
        priority: string;
        due: string;
        project_id: string;
        include_cancelled: boolean;
    };
    statuses: SelectOption<TaskStatus>[];
    priorities: SelectOption<TaskPriority>[];
}

export default function TasksIndex({
    tasks,
    projects,
    viewCounts,
    filters,
    statuses,
    priorities,
}: TasksIndexProps) {
    const [status, setStatus] = useState(filters.status);
    const [priority, setPriority] = useState(filters.priority);
    const [due, setDue] = useState(filters.due);
    const [projectId, setProjectId] = useState(filters.project_id);

    const handleViewChange = (nextView: TaskView) => {
        setStatus('');
        router.get(
            '/tasks',
            {
                view: nextView,
                priority,
                due,
                project_id: projectId,
            },
            { preserveState: true, replace: true },
        );
    };

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/tasks',
            {
                view: status === '' ? filters.view : undefined,
                status,
                priority,
                due,
                project_id: projectId,
            },
            { preserveState: true, replace: true },
        );
    };

    const handleReset = () => {
        setStatus('');
        setPriority('');
        setDue('');
        setProjectId('');
        router.get('/tasks', {}, { replace: true });
    };

    const viewTabs: { key: TaskView; label: string }[] = [
        { key: 'active', label: 'Active' },
        { key: 'completed', label: 'Completed' },
        { key: 'cancelled', label: 'Cancelled' },
        { key: 'all', label: 'All' },
    ];

    return (
        <AppLayout title="Tasks">
            <div className="space-y-5">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="inline-flex flex-wrap gap-1 rounded-lg border border-slate-200 bg-white p-1">
                        {viewTabs.map((tab) => {
                            const isActive = status === '' && filters.view === tab.key;

                            return (
                                <button
                                    key={tab.key}
                                    type="button"
                                    onClick={() => handleViewChange(tab.key)}
                                    className={`inline-flex cursor-pointer items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-medium transition ${
                                        isActive
                                            ? 'bg-indigo-600 text-white'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                                    }`}
                                >
                                    <span>{tab.label}</span>
                                    <span
                                        className={`rounded-full px-1.5 py-0.5 text-[10px] tabular-nums ${
                                            isActive
                                                ? 'bg-indigo-500 text-white'
                                                : 'bg-slate-100 text-slate-600'
                                        }`}
                                    >
                                        {viewCounts[tab.key]}
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                    <p className="text-sm text-slate-500">
                        Showing {tasks.from ?? 0}–{tasks.to ?? 0} of {tasks.total} authorized tasks.
                    </p>
                </div>

                <Card className="p-4">
                    <form
                        onSubmit={handleFilter}
                        className="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-end"
                    >
                        <div className="md:col-span-3">
                            <Label htmlFor="project_id" className="text-xs">
                                Project
                            </Label>
                            <select
                                id="project_id"
                                value={projectId}
                                onChange={(e) => setProjectId(e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700"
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
                            <Label htmlFor="status" className="text-xs">
                                Status
                            </Label>
                            <select
                                id="status"
                                value={status}
                                onChange={(e) => setStatus(e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700"
                            >
                                <option value="">Current tab</option>
                                {statuses.map((s) => (
                                    <option key={s.value} value={s.value}>
                                        {s.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="md:col-span-2">
                            <Label htmlFor="priority" className="text-xs">
                                Priority
                            </Label>
                            <select
                                id="priority"
                                value={priority}
                                onChange={(e) => setPriority(e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700"
                            >
                                <option value="">All</option>
                                {priorities.map((p) => (
                                    <option key={p.value} value={p.value}>
                                        {p.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="md:col-span-3">
                            <Label htmlFor="due" className="text-xs">
                                Due on or before
                            </Label>
                            <Input
                                id="due"
                                type="date"
                                value={due}
                                onChange={(e) => setDue(e.target.value)}
                                className="mt-1"
                            />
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
                                    <th className="px-4 py-3">Task</th>
                                    <th className="px-4 py-3">Project</th>
                                    <th className="px-4 py-3">Priority</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3">Due Date</th>
                                    <th className="px-4 py-3">Est. Hours</th>
                                    <th className="px-4 py-3 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {tasks.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-10 text-center text-sm text-slate-500"
                                        >
                                            No tasks match your current filters.
                                        </td>
                                    </tr>
                                ) : (
                                    tasks.data.map((task) => (
                                        <tr key={task.id} className="hover:bg-slate-50/70">
                                            <td className="px-4 py-3">
                                                <div className="flex flex-wrap items-center gap-1.5 font-medium text-slate-900">
                                                    <span>{task.title}</span>
                                                    {task.was_reopened &&
                                                        task.status !== 'completed' &&
                                                        task.status !== 'cancelled' && (
                                                            <Badge tone="warning">Reopened</Badge>
                                                        )}
                                                </div>
                                                <div className="text-xs text-slate-500">
                                                    {task.assignees.length > 0
                                                        ? task.assignees
                                                              .map((a) => a.name)
                                                              .join(', ')
                                                        : 'Unassigned'}
                                                </div>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {task.project ? (
                                                    <Link
                                                        href={`/projects/${task.project.id}`}
                                                        className="font-mono text-indigo-600 hover:underline"
                                                    >
                                                        {task.project.code}
                                                    </Link>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge
                                                    tone={
                                                        task.priority === 'critical'
                                                            ? 'danger'
                                                            : task.priority === 'high'
                                                              ? 'warning'
                                                              : 'neutral'
                                                    }
                                                >
                                                    <span className="capitalize">
                                                        {task.priority}
                                                    </span>
                                                </Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge
                                                    tone={
                                                        task.status === 'completed'
                                                            ? 'success'
                                                            : task.status === 'blocked'
                                                              ? 'danger'
                                                              : task.status === 'in_progress'
                                                                ? 'info'
                                                                : 'neutral'
                                                    }
                                                >
                                                    <span className="capitalize">
                                                        {task.status.replace('_', ' ')}
                                                    </span>
                                                </Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {formatDateOnly(task.due_date)}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-600">
                                                {task.estimated_hours ?? '—'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-right">
                                                <Link
                                                    href={`/tasks/${task.id}`}
                                                    className="text-xs font-medium text-indigo-600 hover:text-indigo-500"
                                                >
                                                    Open
                                                </Link>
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
