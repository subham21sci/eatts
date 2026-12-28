import { Link, router, useForm } from '@inertiajs/react';
import { Archive, Pencil, Plus, Trash2, UserPlus } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly } from '@/lib/datetime';
import type {
    ManagerOption,
    ProjectMemberItem,
    ProjectMemberRole,
    ProjectStatus,
    SelectOption,
    TaskListItem,
} from '@/types';

interface ProjectShowProps {
    project: {
        id: number;
        code: string;
        name: string;
        description: string | null;
        client_name: string | null;
        status: ProjectStatus;
        starts_on: string | null;
        due_on: string | null;
        archived_at: string | null;
        created_by_name: string | null;
    };
    summary: {
        total: number;
        todo: number;
        in_progress: number;
        blocked: number;
        completed: number;
        cancelled: number;
    };
    members: ProjectMemberItem[];
    tasks: TaskListItem[];
    taskView: 'active' | 'completed' | 'cancelled' | 'all';
    availableEmployees: ManagerOption[];
    memberRoles: SelectOption<ProjectMemberRole>[];
    canUpdate: boolean;
    canArchive: boolean;
    canDelete: boolean;
    deleteBlockReason: string | null;
    canManageMembers: boolean;
    canCreateTask: boolean;
}

export default function ProjectShow({
    project,
    summary,
    members,
    tasks,
    taskView,
    availableEmployees,
    memberRoles,
    canUpdate,
    canArchive,
    canDelete,
    deleteBlockReason,
    canManageMembers,
    canCreateTask,
}: ProjectShowProps) {
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const memberForm = useForm({
        employee_id: '',
        project_role: 'member' as ProjectMemberRole,
    });

    const handleAddMember = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!memberForm.data.employee_id) return;
        memberForm.post(`/projects/${project.id}/members`, {
            onSuccess: () => memberForm.reset('employee_id'),
        });
    };

    const handleRemoveMember = (memberId: number) => {
        router.delete(`/projects/${project.id}/members/${memberId}`, { preserveScroll: true });
    };

    const handleArchive = () => {
        router.post(`/projects/${project.id}/archive`);
    };

    const handleConfirmDelete = () => {
        setDeleting(true);
        router.delete(`/projects/${project.id}`, {
            onFinish: () => {
                setDeleting(false);
                setConfirmDelete(false);
            },
        });
    };

    return (
        <AppLayout title={`${project.code} — ${project.name}`}>
            <div className="space-y-6">
                <Card className="p-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-mono text-xs font-medium text-slate-500">
                                    {project.code}
                                </span>
                                <h2 className="text-xl font-semibold text-slate-900">
                                    {project.name}
                                </h2>
                                <Badge
                                    tone={
                                        project.status === 'active'
                                            ? 'success'
                                            : project.status === 'archived'
                                              ? 'danger'
                                              : project.status === 'on_hold'
                                                ? 'warning'
                                                : 'neutral'
                                    }
                                >
                                    <span className="capitalize">
                                        {project.status.replace('_', ' ')}
                                    </span>
                                </Badge>
                            </div>
                            <p className="mt-1 text-sm text-slate-500">
                                Client: {project.client_name ?? 'Internal'} &middot; Start:{' '}
                                {formatDateOnly(project.starts_on)} &middot; Due:{' '}
                                {formatDateOnly(project.due_on)}
                            </p>
                            {project.description && (
                                <p className="mt-3 max-w-3xl text-sm text-slate-700">
                                    {project.description}
                                </p>
                            )}
                        </div>

                        <div className="flex flex-wrap gap-2">
                            {canUpdate && (
                                <Link href={`/projects/${project.id}/edit`}>
                                    <Button variant="secondary" size="sm">
                                        <Pencil className="h-3.5 w-3.5" />
                                        Edit
                                    </Button>
                                </Link>
                            )}
                            {canArchive && (
                                <Button variant="secondary" size="sm" onClick={handleArchive}>
                                    <Archive className="h-3.5 w-3.5" />
                                    Archive
                                </Button>
                            )}
                            {canDelete && (
                                <Button
                                    variant="danger"
                                    size="sm"
                                    disabled={deleteBlockReason !== null}
                                    title={deleteBlockReason ?? 'Delete unused project'}
                                    onClick={() => setConfirmDelete(true)}
                                >
                                    <Trash2 className="h-3.5 w-3.5" />
                                    Delete
                                </Button>
                            )}
                        </div>
                    </div>

                    {canDelete && deleteBlockReason !== null && (
                        <p className="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600">
                            {deleteBlockReason}
                        </p>
                    )}

                    {confirmDelete && canDelete && deleteBlockReason === null && (
                        <div className="mt-4 flex flex-col gap-3 rounded-lg border border-rose-200 bg-rose-50 p-4 sm:flex-row sm:items-center sm:justify-between">
                            <p className="text-sm text-rose-800">
                                Permanently delete empty project{' '}
                                <span className="font-semibold">{project.code}</span>? This cannot
                                be undone. An audit log entry will be recorded.
                            </p>
                            <div className="flex shrink-0 gap-2">
                                <Button
                                    variant="secondary"
                                    size="sm"
                                    disabled={deleting}
                                    onClick={() => setConfirmDelete(false)}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    variant="danger"
                                    size="sm"
                                    disabled={deleting}
                                    onClick={handleConfirmDelete}
                                >
                                    {deleting ? 'Deleting...' : 'Confirm Delete'}
                                </Button>
                            </div>
                        </div>
                    )}

                    <div className="mt-6 grid grid-cols-2 gap-3 border-t border-slate-100 pt-5 sm:grid-cols-3 lg:grid-cols-6">
                        {[
                            ['Total', summary.total],
                            ['To Do', summary.todo],
                            ['In Progress', summary.in_progress],
                            ['Blocked', summary.blocked],
                            ['Completed', summary.completed],
                            ['Cancelled', summary.cancelled],
                        ].map(([label, count]) => (
                            <div key={label} className="rounded-lg bg-slate-50 p-3 text-center">
                                <p className="text-[11px] font-medium uppercase text-slate-500">
                                    {label}
                                </p>
                                <p className="mt-1 text-xl font-semibold tabular-nums text-slate-900">
                                    {count}
                                </p>
                            </div>
                        ))}
                    </div>
                </Card>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="overflow-hidden lg:col-span-2">
                        <div className="flex flex-col gap-3 border-b border-slate-200 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex flex-wrap items-center gap-3">
                                <h3 className="text-sm font-semibold text-slate-900">
                                    Tasks ({tasks.length})
                                </h3>
                                <div className="inline-flex flex-wrap gap-1 rounded-lg border border-slate-200 bg-slate-50 p-0.5">
                                    {(
                                        [
                                            ['active', 'Active'],
                                            ['completed', 'Completed'],
                                            ['cancelled', 'Cancelled'],
                                            ['all', 'All'],
                                        ] as const
                                    ).map(([key, label]) => (
                                        <button
                                            key={key}
                                            type="button"
                                            onClick={() =>
                                                router.get(
                                                    `/projects/${project.id}`,
                                                    { task_view: key },
                                                    { preserveState: true, preserveScroll: true, replace: true },
                                                )
                                            }
                                            className={`cursor-pointer rounded-md px-2.5 py-1 text-xs font-medium transition ${
                                                taskView === key
                                                    ? 'bg-white text-indigo-600 shadow-xs'
                                                    : 'text-slate-600 hover:text-slate-900'
                                            }`}
                                        >
                                            {label}
                                        </button>
                                    ))}
                                </div>
                            </div>
                            {canCreateTask && project.status !== 'archived' && (
                                <Link href={`/projects/${project.id}/tasks/create`}>
                                    <Button size="sm">
                                        <Plus className="h-3.5 w-3.5" />
                                        Add Task
                                    </Button>
                                </Link>
                            )}
                        </div>
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                                <thead className="bg-slate-50 text-xs font-medium uppercase text-slate-500">
                                    <tr>
                                        <th className="px-4 py-2.5">Title</th>
                                        <th className="px-4 py-2.5">Priority</th>
                                        <th className="px-4 py-2.5">Status</th>
                                        <th className="px-4 py-2.5">Due</th>
                                        <th className="px-4 py-2.5 text-right">View</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {tasks.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={5}
                                                className="px-4 py-8 text-center text-xs text-slate-500"
                                            >
                                                No tasks visible in this project yet.
                                            </td>
                                        </tr>
                                    ) : (
                                        tasks.map((task) => (
                                            <tr key={task.id} className="hover:bg-slate-50/70">
                                                <td className="px-4 py-3">
                                                    <div className="flex flex-wrap items-center gap-1.5 font-medium text-slate-900">
                                                        <span>{task.title}</span>
                                                        {task.was_reopened &&
                                                            task.status !== 'completed' &&
                                                            task.status !== 'cancelled' && (
                                                                <Badge tone="warning">
                                                                    Reopened
                                                                </Badge>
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

                    <Card className="p-5">
                        <h3 className="text-sm font-semibold text-slate-900">
                            Project Members ({members.length})
                        </h3>

                        {canManageMembers && availableEmployees.length > 0 && (
                            <form onSubmit={handleAddMember} className="mt-3 space-y-2">
                                <select
                                    value={memberForm.data.employee_id}
                                    onChange={(e) =>
                                        memberForm.setData('employee_id', e.target.value)
                                    }
                                    className="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                                >
                                    <option value="">Select employee...</option>
                                    {availableEmployees.map((emp) => (
                                        <option key={emp.id} value={emp.id}>
                                            {emp.label}
                                        </option>
                                    ))}
                                </select>
                                <div className="flex gap-2">
                                    <select
                                        value={memberForm.data.project_role}
                                        onChange={(e) =>
                                            memberForm.setData(
                                                'project_role',
                                                e.target.value as ProjectMemberRole,
                                            )
                                        }
                                        className="flex-1 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700"
                                    >
                                        {memberRoles.map((r) => (
                                            <option key={r.value} value={r.value}>
                                                {r.label}
                                            </option>
                                        ))}
                                    </select>
                                    <Button
                                        type="submit"
                                        size="sm"
                                        disabled={
                                            memberForm.processing || !memberForm.data.employee_id
                                        }
                                    >
                                        <UserPlus className="h-3.5 w-3.5" />
                                        Add
                                    </Button>
                                </div>
                            </form>
                        )}

                        <ul className="mt-4 divide-y divide-slate-100 text-xs">
                            {members.map((member) => (
                                <li
                                    key={member.id}
                                    className="flex items-center justify-between gap-2 py-2.5"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate font-medium text-slate-900">
                                            {member.name}
                                        </p>
                                        <p className="text-slate-500">
                                            {member.employee_code} &middot;{' '}
                                            <span className="capitalize">{member.project_role}</span>
                                        </p>
                                    </div>
                                    {canManageMembers && (
                                        <button
                                            type="button"
                                            onClick={() => handleRemoveMember(member.id)}
                                            className="cursor-pointer rounded p-1 text-slate-400 hover:bg-rose-50 hover:text-rose-600"
                                            title="Remove member"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
