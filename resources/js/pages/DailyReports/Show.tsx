import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Check, Pencil, RotateCcw, Send } from 'lucide-react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime, formatDuration } from '@/lib/datetime';
import type { DailyReportStatus, SharedProps } from '@/types';

interface DailyReportShowProps {
    report: {
        id: number;
        work_date: string;
        completed_work: string | null;
        work_in_progress: string | null;
        pending_work: string | null;
        blockers: string | null;
        notes: string | null;
        status: DailyReportStatus;
        submitted_at: string | null;
        reviewed_by: string | null;
        reviewed_at: string | null;
        employee: { id: number; employee_code: string; name: string };
        tasks: Array<{
            id: number;
            task_id: number;
            title: string;
            project_code: string;
            summary: string | null;
        }>;
        approvals: Array<{
            id: number;
            status: string;
            decision_note: string | null;
            decided_by: string | null;
            decided_at: string | null;
            created_at: string | null;
        }>;
    };
    trackedSummary: Array<{
        task_id: number;
        task_title: string;
        project_code: string;
        total_seconds: number;
    }>;
    canEdit: boolean;
    canSubmit: boolean;
    canReview: boolean;
}

export default function DailyReportShow({
    report,
    trackedSummary,
    canEdit,
    canSubmit,
    canReview,
}: DailyReportShowProps) {
    const { props } = usePage<SharedProps>();
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const reviewForm = useForm({
        decision: 'approved' as 'approved' | 'changes_requested',
        decision_note: '',
    });

    const handleSubmitReport = () => {
        router.post(`/daily-reports/${report.id}/submit`);
    };

    const handleReview = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        reviewForm.post(`/daily-reports/${report.id}/review`, {
            onSuccess: () => reviewForm.reset('decision_note'),
        });
    };

    return (
        <AppLayout title={`Daily Report — ${formatDateOnly(report.work_date)}`}>
            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        href="/daily-reports"
                        className="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 hover:text-slate-900"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        Back to Reports
                    </Link>

                    <div className="flex flex-wrap gap-2">
                        {canEdit && (
                            <Link href={`/daily-reports/${report.id}/edit`}>
                                <Button variant="secondary" size="sm">
                                    <Pencil className="h-3.5 w-3.5" />
                                    Edit
                                </Button>
                            </Link>
                        )}
                        {canSubmit && (
                            <Button size="sm" onClick={handleSubmitReport}>
                                <Send className="h-3.5 w-3.5" />
                                {report.status === 'changes_requested'
                                    ? 'Resubmit for Review'
                                    : 'Submit Report'}
                            </Button>
                        )}
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <Card className="p-6">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h2 className="text-lg font-semibold text-slate-900">
                                        {report.employee.name}{' '}
                                        <span className="font-mono text-xs text-slate-500">
                                            ({report.employee.employee_code})
                                        </span>
                                    </h2>
                                    <p className="text-xs text-slate-500">
                                        Work Date: {formatDateOnly(report.work_date)} (IST)
                                        {report.submitted_at
                                            ? ` · Submitted ${formatDateTime(
                                                  report.submitted_at,
                                                  displayTimezone,
                                              )}`
                                            : ''}
                                    </p>
                                </div>
                                <Badge
                                    tone={
                                        report.status === 'approved'
                                            ? 'success'
                                            : report.status === 'submitted'
                                              ? 'info'
                                              : report.status === 'changes_requested'
                                                ? 'warning'
                                                : 'neutral'
                                    }
                                >
                                    <span className="capitalize">
                                        {report.status.replace('_', ' ')}
                                    </span>
                                </Badge>
                            </div>

                            <div className="mt-6 space-y-4 border-t border-slate-100 pt-5 text-sm">
                                {[
                                    ['Completed Work', report.completed_work],
                                    ['Work in Progress', report.work_in_progress],
                                    ['Pending Work', report.pending_work],
                                    ['Blockers', report.blockers],
                                    ['Additional Notes', report.notes],
                                ].map(([label, text]) => (
                                    <div key={label}>
                                        <h3 className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                            {label}
                                        </h3>
                                        <p className="mt-1 whitespace-pre-wrap text-slate-800">
                                            {text || '—'}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </Card>

                        <Card className="p-6">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Linked Tasks ({report.tasks.length})
                            </h3>
                            {report.tasks.length === 0 ? (
                                <p className="mt-2 text-xs text-slate-500">
                                    No tasks linked to this report.
                                </p>
                            ) : (
                                <ul className="mt-3 divide-y divide-slate-100 text-sm">
                                    {report.tasks.map((task) => (
                                        <li key={task.id} className="py-2.5">
                                            <Link
                                                href={`/tasks/${task.task_id}`}
                                                className="font-medium text-indigo-600 hover:underline"
                                            >
                                                [{task.project_code}] {task.title}
                                            </Link>
                                            {task.summary && (
                                                <p className="mt-0.5 text-xs text-slate-600">
                                                    {task.summary}
                                                </p>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    </div>

                    <div className="space-y-6">
                        {canReview && (
                            <Card className="p-5">
                                <h3 className="text-sm font-semibold text-slate-900">
                                    Review Report
                                </h3>
                                <form onSubmit={handleReview} className="mt-3 space-y-3">
                                    <div className="flex gap-2">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant={
                                                reviewForm.data.decision === 'approved'
                                                    ? 'primary'
                                                    : 'secondary'
                                            }
                                            onClick={() =>
                                                reviewForm.setData('decision', 'approved')
                                            }
                                            className="flex-1"
                                        >
                                            <Check className="h-3.5 w-3.5" />
                                            Approve
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant={
                                                reviewForm.data.decision === 'changes_requested'
                                                    ? 'danger'
                                                    : 'secondary'
                                            }
                                            onClick={() =>
                                                reviewForm.setData('decision', 'changes_requested')
                                            }
                                            className="flex-1"
                                        >
                                            <RotateCcw className="h-3.5 w-3.5" />
                                            Changes
                                        </Button>
                                    </div>
                                    <div>
                                        <Label htmlFor="decision_note" className="text-xs">
                                            Review comment{' '}
                                            {reviewForm.data.decision === 'changes_requested'
                                                ? '(required)'
                                                : '(optional)'}
                                        </Label>
                                        <textarea
                                            id="decision_note"
                                            rows={3}
                                            required={
                                                reviewForm.data.decision === 'changes_requested'
                                            }
                                            value={reviewForm.data.decision_note}
                                            onChange={(e) =>
                                                reviewForm.setData('decision_note', e.target.value)
                                            }
                                            className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900"
                                        />
                                        <InputError message={reviewForm.errors.decision_note} />
                                    </div>
                                    <Button
                                        type="submit"
                                        size="sm"
                                        className="w-full"
                                        disabled={reviewForm.processing}
                                    >
                                        {reviewForm.processing ? 'Saving...' : 'Submit Review'}
                                    </Button>
                                </form>
                            </Card>
                        )}

                        <Card className="p-5">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Tracked Time Summary ({formatDateOnly(report.work_date)})
                            </h3>
                            {trackedSummary.length === 0 ? (
                                <p className="mt-2 text-xs text-slate-500">
                                    No task timers logged on this date.
                                </p>
                            ) : (
                                <ul className="mt-3 divide-y divide-slate-100 text-xs">
                                    {trackedSummary.map((item) => (
                                        <li
                                            key={item.task_id}
                                            className="flex items-center justify-between gap-2 py-2"
                                        >
                                            <span className="truncate text-slate-700">
                                                [{item.project_code}] {item.task_title}
                                            </span>
                                            <span className="font-mono font-medium text-slate-900">
                                                {formatDuration(item.total_seconds)}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>

                        <Card className="p-5">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Review History
                            </h3>
                            {report.approvals.length === 0 ? (
                                <p className="mt-2 text-xs text-slate-500">
                                    Not submitted for review yet.
                                </p>
                            ) : (
                                <ul className="mt-3 space-y-3 text-xs">
                                    {report.approvals.map((entry) => (
                                        <li
                                            key={entry.id}
                                            className="border-l-2 border-indigo-200 pl-3"
                                        >
                                            <p className="font-medium capitalize text-slate-900">
                                                {entry.status.replace('_', ' ')}
                                            </p>
                                            <p className="text-slate-500">
                                                {entry.decided_by
                                                    ? `Reviewed by ${entry.decided_by} · ${formatDateTime(
                                                          entry.decided_at,
                                                          displayTimezone,
                                                      )}`
                                                    : `Submitted ${formatDateTime(
                                                          entry.created_at,
                                                          displayTimezone,
                                                      )}`}
                                            </p>
                                            {entry.decision_note && (
                                                <p className="mt-0.5 text-slate-600">
                                                    &ldquo;{entry.decision_note}&rdquo;
                                                </p>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
