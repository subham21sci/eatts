import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Pencil, Trash2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime } from '@/lib/datetime';
import type {
    ManagerOption,
    SelectOption,
    SharedProps,
    TaskAssigneeItem,
    TaskCommentItem,
    TaskCommentType,
    TaskPriority,
    TaskStatus,
    TaskStatusHistoryItem,
} from '@/types';

interface TaskShowProps {
    task: {
        id: number;
        title: string;
        description: string | null;
        priority: TaskPriority;
        status: TaskStatus;
        was_reopened?: boolean;
        estimated_hours: string | null;
        due_date: string | null;
        created_by_name: string | null;
        project: { id: number; code: string; name: string; status: string };
        assignees: TaskAssigneeItem[];
        comments: TaskCommentItem[];
        status_histories: TaskStatusHistoryItem[];
    };
    projectMembers: ManagerOption[];
    availableStatuses: SelectOption<TaskStatus>[];
    commentTypes: SelectOption<TaskCommentType>[];
    canUpdate: boolean;
    canAssign: boolean;
    canUpdateStatus: boolean;
    canComment: boolean;
    canDelete: boolean;
    deleteBlockReason: string | null;
}

export default function TaskShow({
    task,
    projectMembers,
    availableStatuses,
    commentTypes,
    canUpdate,
    canAssign,
    canUpdateStatus,
    canComment,
    canDelete,
    deleteBlockReason,
}: TaskShowProps) {
    const { props } = usePage<SharedProps>();
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const statusForm = useForm({
        status: availableStatuses[0]?.value ?? ('' as '' | TaskStatus),
        note: '',
    });

    const assignForm = useForm({
        assignee_ids: task.assignees.map((a) => a.id),
    });

    const commentForm = useForm({
        comment_type: 'comment' as TaskCommentType,
        body: '',
    });

    const [showAssignEditor, setShowAssignEditor] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [deleting, setDeleting] = useState(false);

    const isClosed = task.status === 'completed' || task.status === 'cancelled';

    const handleConfirmDelete = () => {
        setDeleting(true);
        router.delete(`/tasks/${task.id}`, {
            onFinish: () => {
                setDeleting(false);
                setConfirmDelete(false);
            },
        });
    };

    const toggleAssignee = (employeeId: number) => {
        const exists = assignForm.data.assignee_ids.includes(employeeId);
        assignForm.setData(
            'assignee_ids',
            exists
                ? assignForm.data.assignee_ids.filter((id) => id !== employeeId)
                : [...assignForm.data.assignee_ids, employeeId],
        );
    };

    const handleStatusSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        statusForm.post(`/tasks/${task.id}/status`, {
            onSuccess: () => statusForm.reset('note'),
        });
    };

    const handleAssignSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        assignForm.post(`/tasks/${task.id}/assignments`, {
            onSuccess: () => setShowAssignEditor(false),
        });
    };

    const handleCommentSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        commentForm.post(`/tasks/${task.id}/comments`, {
            onSuccess: () => commentForm.reset('body'),
        });
    };

    return (
        <AppLayout title={task.title}>
            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        href="/tasks"
                        className="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 hover:text-slate-900"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        Back to Tasks
                    </Link>

                    <div className="flex flex-wrap gap-2">
                        {canUpdate && (
                            <Link href={`/tasks/${task.id}/edit`}>
                                <Button variant="secondary" size="sm">
                                    <Pencil className="h-3.5 w-3.5" />
                                    Edit Task
                                </Button>
                            </Link>
                        )}
                        {canDelete && (
                            <Button
                                variant="danger"
                                size="sm"
                                disabled={deleteBlockReason !== null}
                                title={deleteBlockReason ?? 'Delete unused task'}
                                onClick={() => setConfirmDelete(true)}
                            >
                                <Trash2 className="h-3.5 w-3.5" />
                                Delete Task
                            </Button>
                        )}
                    </div>
                </div>

                {canDelete && deleteBlockReason !== null && (
                    <p className="rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600">
                        {deleteBlockReason}
                    </p>
                )}

                {confirmDelete && canDelete && deleteBlockReason === null && (
                    <div className="flex flex-col gap-3 rounded-lg border border-rose-200 bg-rose-50 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-sm text-rose-800">
                            Permanently delete unused task{' '}
                            <span className="font-semibold">{task.title}</span>? This cannot be
                            undone. An audit log entry will be recorded.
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

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <Card className="p-6">
                            <div className="flex flex-wrap items-center gap-2">
                                <Link
                                    href={`/projects/${task.project.id}`}
                                    className="font-mono text-xs font-medium text-indigo-600 hover:underline"
                                >
                                    {task.project.code}
                                </Link>
                                <Badge
                                    tone={
                                        task.priority === 'critical'
                                            ? 'danger'
                                            : task.priority === 'high'
                                              ? 'warning'
                                              : 'neutral'
                                    }
                                >
                                    <span className="capitalize">{task.priority}</span>
                                </Badge>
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
                                {task.was_reopened && !isClosed && (
                                    <Badge tone="warning">Reopened</Badge>
                                )}
                            </div>
                            <h2 className="mt-2 text-xl font-semibold text-slate-900">
                                {task.title}
                            </h2>
                            {isClosed && (
                                <p className="mt-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600">
                                    This task is {task.status}. Time tracking is stopped and
                                    disabled.{' '}
                                    {canUpdateStatus
                                        ? 'Reopen it with a reason note to resume work.'
                                        : 'Only a Manager or Admin can reopen it with a reason.'}
                                </p>
                            )}
                            {task.description && (
                                <p className="mt-3 whitespace-pre-wrap text-sm text-slate-700">
                                    {task.description}
                                </p>
                            )}

                            <dl className="mt-6 grid grid-cols-2 gap-4 border-t border-slate-100 pt-4 text-xs sm:grid-cols-4">
                                <div>
                                    <dt className="text-slate-500">Due Date</dt>
                                    <dd className="mt-1 font-medium text-slate-900">
                                        {formatDateOnly(task.due_date)}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-slate-500">Estimated Hours</dt>
                                    <dd className="mt-1 font-mono font-medium text-slate-900">
                                        {task.estimated_hours ?? '—'}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-slate-500">Created By</dt>
                                    <dd className="mt-1 font-medium text-slate-900">
                                        {task.created_by_name ?? '—'}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-slate-500">Project</dt>
                                    <dd className="mt-1 font-medium text-slate-900">
                                        {task.project.name}
                                    </dd>
                                </div>
                            </dl>
                        </Card>

                        <Card className="p-6">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Comments, Updates &amp; Blockers
                            </h3>

                            {canComment && (
                                <form onSubmit={handleCommentSubmit} className="mt-4 space-y-3">
                                    <div className="flex flex-wrap gap-2">
                                        <select
                                            value={commentForm.data.comment_type}
                                            onChange={(e) =>
                                                commentForm.setData(
                                                    'comment_type',
                                                    e.target.value as TaskCommentType,
                                                )
                                            }
                                            className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-700"
                                        >
                                            {commentTypes.map((type) => (
                                                <option key={type.value} value={type.value}>
                                                    {type.label}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <textarea
                                        rows={3}
                                        required
                                        value={commentForm.data.body}
                                        onChange={(e) =>
                                            commentForm.setData('body', e.target.value)
                                        }
                                        placeholder="Share a progress update, question, or blocker explanation..."
                                        className="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                                    />
                                    <InputError message={commentForm.errors.body} />
                                    <div className="flex justify-end">
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={commentForm.processing}
                                        >
                                            {commentForm.processing ? 'Posting...' : 'Post Update'}
                                        </Button>
                                    </div>
                                </form>
                            )}

                            <ul className="mt-5 divide-y divide-slate-100 text-sm">
                                {task.comments.length === 0 ? (
                                    <li className="py-4 text-xs text-slate-500">
                                        No comments yet.
                                    </li>
                                ) : (
                                    task.comments.map((comment) => (
                                        <li key={comment.id} className="space-y-1 py-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                                                <div className="flex items-center gap-2">
                                                    <span className="font-semibold text-slate-900">
                                                        {comment.author_name}
                                                    </span>
                                                    <Badge
                                                        tone={
                                                            comment.comment_type === 'blocker'
                                                                ? 'danger'
                                                                : comment.comment_type ===
                                                                    'progress_update'
                                                                  ? 'info'
                                                                  : 'neutral'
                                                        }
                                                    >
                                                        <span className="capitalize">
                                                            {comment.comment_type.replace('_', ' ')}
                                                        </span>
                                                    </Badge>
                                                </div>
                                                <span className="text-slate-400">
                                                    {formatDateTime(
                                                        comment.created_at,
                                                        displayTimezone,
                                                    )}
                                                </span>
                                            </div>
                                            <p className="whitespace-pre-wrap text-sm text-slate-700">
                                                {comment.body}
                                            </p>
                                        </li>
                                    ))
                                )}
                            </ul>
                        </Card>
                    </div>

                    <div className="space-y-6">
                        {canUpdateStatus && (
                            <Card className="p-5">
                                <h3 className="text-sm font-semibold text-slate-900">
                                    Update Status
                                </h3>
                                <form onSubmit={handleStatusSubmit} className="mt-3 space-y-3">
                                    <select
                                        value={statusForm.data.status}
                                        onChange={(e) =>
                                            statusForm.setData(
                                                'status',
                                                e.target.value as TaskStatus,
                                            )
                                        }
                                        className="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
                                    >
                                        {availableStatuses.map((s) => (
                                            <option key={s.value} value={s.value}>
                                                {s.label}
                                            </option>
                                        ))}
                                    </select>
                                    <div>
                                        <Label htmlFor="status_note" className="text-xs">
                                            Note{' '}
                                            {statusForm.data.status === 'blocked'
                                                ? '(required for blocker)'
                                                : isClosed
                                                  ? '(required to reopen)'
                                                  : '(optional)'}
                                        </Label>
                                        <textarea
                                            id="status_note"
                                            rows={2}
                                            required={
                                                statusForm.data.status === 'blocked' || isClosed
                                            }
                                            value={statusForm.data.note}
                                            onChange={(e) =>
                                                statusForm.setData('note', e.target.value)
                                            }
                                            className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                                        />
                                        <InputError message={statusForm.errors.note} />
                                    </div>
                                    <Button
                                        type="submit"
                                        size="sm"
                                        className="w-full"
                                        disabled={statusForm.processing || !statusForm.data.status}
                                    >
                                        {statusForm.processing ? 'Updating...' : 'Apply Status'}
                                    </Button>
                                </form>
                            </Card>
                        )}

                        <Card className="p-5">
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-semibold text-slate-900">Assignees</h3>
                                {canAssign && (
                                    <button
                                        type="button"
                                        onClick={() => setShowAssignEditor(!showAssignEditor)}
                                        className="cursor-pointer text-xs font-medium text-indigo-600 hover:underline"
                                    >
                                        {showAssignEditor ? 'Close' : 'Reassign'}
                                    </button>
                                )}
                            </div>

                            {showAssignEditor ? (
                                <form onSubmit={handleAssignSubmit} className="mt-3 space-y-2">
                                    {projectMembers.map((member) => (
                                        <label
                                            key={member.id}
                                            className="flex cursor-pointer items-center gap-2 text-xs text-slate-700"
                                        >
                                            <input
                                                type="checkbox"
                                                checked={assignForm.data.assignee_ids.includes(
                                                    member.id,
                                                )}
                                                onChange={() => toggleAssignee(member.id)}
                                                className="h-4 w-4 rounded border-slate-300 text-indigo-600"
                                            />
                                            <span>{member.label}</span>
                                        </label>
                                    ))}
                                    <Button
                                        type="submit"
                                        size="sm"
                                        className="mt-2 w-full"
                                        disabled={assignForm.processing}
                                    >
                                        Save Assignments
                                    </Button>
                                </form>
                            ) : (
                                <ul className="mt-3 space-y-2 text-xs">
                                    {task.assignees.length === 0 ? (
                                        <li className="text-slate-500">Unassigned</li>
                                    ) : (
                                        task.assignees.map((assignee) => (
                                            <li key={assignee.id} className="text-slate-700">
                                                <span className="font-medium text-slate-900">
                                                    {assignee.name}
                                                </span>{' '}
                                                <span className="font-mono text-slate-400">
                                                    ({assignee.employee_code})
                                                </span>
                                            </li>
                                        ))
                                    )}
                                </ul>
                            )}
                        </Card>

                        <Card className="p-5">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Status History (Immutable)
                            </h3>
                            <ul className="mt-3 space-y-3 text-xs">
                                {task.status_histories.map((entry) => (
                                    <li
                                        key={entry.id}
                                        className="border-l-2 border-indigo-200 pl-3"
                                    >
                                        <p className="font-medium text-slate-900">
                                            {entry.from_status
                                                ? `${entry.from_status.replace('_', ' ')} → `
                                                : ''}
                                            <span className="capitalize">
                                                {entry.to_status.replace('_', ' ')}
                                            </span>
                                        </p>
                                        <p className="text-slate-500">
                                            {entry.changed_by_name} &middot;{' '}
                                            {formatDateTime(entry.changed_at, displayTimezone)}
                                        </p>
                                        {entry.note && (
                                            <p className="mt-0.5 text-slate-600">{entry.note}</p>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
