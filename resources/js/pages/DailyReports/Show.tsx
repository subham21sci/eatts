import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Check,
    Clock3,
    Eye,
    Lock,
    Pencil,
    RotateCcw,
    Send,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime, formatDuration } from '@/lib/datetime';
import type { DailyReportSnapshot, DailyReportStatus, SharedProps } from '@/types';

interface DailyReportShowProps {
    report: {
        id: number;
        work_date: string;
        source_mode: 'manual' | 'auto';
        completed_work: string | null;
        work_in_progress: string | null;
        pending_work: string | null;
        blockers: string | null;
        notes: string | null;
        employee_explanation: string | null;
        correction_request_note: string | null;
        manager_remarks: string | null;
        generated_snapshot: DailyReportSnapshot | null;
        generated_at: string | null;
        generation_version: number;
        has_incomplete_timer: boolean;
        has_pending_correction: boolean;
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

function statusTone(status: DailyReportStatus) {
    if (status === 'approved') return 'success';
    if (status === 'submitted' || status === 'under_manager_review') return 'info';
    if (status === 'clarification_requested' || status === 'changes_requested') return 'warning';
    return 'neutral';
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
    const isAuto = report.source_mode === 'auto' && report.generated_snapshot !== null;
    const snap = report.generated_snapshot;

    const employeeReviewForm = useForm({
        employee_explanation: report.employee_explanation ?? '',
        blockers: report.blockers ?? '',
        notes: report.notes ?? '',
        correction_request_note: report.correction_request_note ?? '',
    });

    const reviewForm = useForm({
        decision: 'approved' as 'approved' | 'changes_requested',
        decision_note: '',
    });

    const handleSaveEmployeeNotes = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        employeeReviewForm.put(`/daily-reports/${report.id}/review-notes`, {
            preserveScroll: true,
        });
    };

    const handleSubmitReport = () => {
        router.post(`/daily-reports/${report.id}/submit`, {}, { preserveScroll: true });
    };

    const handleStartManagerReview = () => {
        router.post(`/daily-reports/${report.id}/start-review`, {}, { preserveScroll: true });
    };

    const handleReview = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        reviewForm.post(`/daily-reports/${report.id}/review`, {
            preserveScroll: true,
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
                        {canEdit && !isAuto && (
                            <Link href={`/daily-reports/${report.id}/edit`}>
                                <Button variant="secondary" size="sm">
                                    <Pencil className="h-3.5 w-3.5" />
                                    Edit Legacy Draft
                                </Button>
                            </Link>
                        )}
                        {canReview && report.status === 'submitted' && (
                            <Button
                                variant="secondary"
                                size="sm"
                                onClick={handleStartManagerReview}
                            >
                                <Eye className="h-3.5 w-3.5" />
                                Start Review
                            </Button>
                        )}
                        {canSubmit && (
                            <Button size="sm" onClick={handleSubmitReport}>
                                <Send className="h-3.5 w-3.5" />
                                {report.status === 'clarification_requested' ||
                                report.status === 'changes_requested'
                                    ? 'Resubmit for Review'
                                    : 'Submit Review'}
                            </Button>
                        )}
                    </div>
                </div>

                {/* Header card */}
                <Card className="p-6">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="text-lg font-semibold text-slate-900">
                                    {report.employee.name}{' '}
                                    <span className="font-mono text-xs text-slate-500">
                                        ({report.employee.employee_code})
                                    </span>
                                </h2>
                                <Badge tone={isAuto ? 'info' : 'neutral'}>
                                    {isAuto
                                        ? `System Generated v${report.generation_version}`
                                        : 'Legacy Manual Report'}
                                </Badge>
                            </div>
                            <p className="mt-1 text-xs text-slate-500">
                                Work Date: {formatDateOnly(report.work_date)} (IST)
                                {report.generated_at
                                    ? ` · Generated ${formatDateTime(report.generated_at, displayTimezone)}`
                                    : ''}
                                {report.submitted_at
                                    ? ` · Submitted ${formatDateTime(report.submitted_at, displayTimezone)}`
                                    : ''}
                            </p>
                        </div>
                        <Badge tone={statusTone(report.status)}>
                            <span className="capitalize">
                                {report.status.replaceAll('_', ' ')}
                            </span>
                        </Badge>
                    </div>

                    {isAuto && snap && snap.warnings.length > 0 && (
                        <div className="mt-4 space-y-2">
                            {snap.warnings.map((warning, idx) => (
                                <div
                                    key={`${warning.type}-${idx}`}
                                    className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-800"
                                >
                                    <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                                    <span>{warning.message}</span>
                                </div>
                            ))}
                        </div>
                    )}
                </Card>

                {/* System-collected metrics for auto reports */}
                {isAuto && snap && (
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                        <Card className="p-4">
                            <p className="text-xs font-medium text-slate-500">Net Attendance</p>
                            <p className="mt-1 font-mono text-xl font-semibold text-slate-900">
                                {formatDuration(snap.totals.net_attendance_seconds)}
                            </p>
                            <p className="mt-0.5 text-[11px] text-slate-400">
                                Breaks: {formatDuration(snap.totals.total_break_seconds)}
                            </p>
                        </Card>
                        <Card className="p-4">
                            <p className="text-xs font-medium text-slate-500">Task Tracked</p>
                            <p className="mt-1 font-mono text-xl font-semibold text-indigo-700">
                                {formatDuration(snap.totals.daily_tracked_seconds)}
                            </p>
                            <p className="mt-0.5 text-[11px] text-slate-400">
                                Deduplicated closed segments
                            </p>
                        </Card>
                        <Card className="p-4">
                            <p className="text-xs font-medium text-slate-500">Untracked Time</p>
                            <p
                                className={`mt-1 font-mono text-xl font-semibold ${
                                    snap.totals.exceeds_attendance
                                        ? 'text-rose-600'
                                        : 'text-slate-900'
                                }`}
                            >
                                {snap.totals.untracked_seconds < 0 ? '-' : ''}
                                {formatDuration(Math.abs(snap.totals.untracked_seconds))}
                            </p>
                            <p className="mt-0.5 text-[11px] text-slate-400">
                                {snap.totals.exceeds_attendance
                                    ? 'Tracked exceeds net attendance'
                                    : 'Reconciliation only (not a score)'}
                            </p>
                        </Card>
                        <Card className="p-4">
                            <p className="text-xs font-medium text-slate-500">Tasks Worked On</p>
                            <p className="mt-1 text-xl font-semibold text-slate-900">
                                {snap.worked_tasks.length}
                            </p>
                            <p className="mt-0.5 text-[11px] text-slate-400">
                                Completed: {snap.completed_tasks.length} · Blocked:{' '}
                                {snap.blocked_tasks.length}
                            </p>
                        </Card>
                    </div>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        {isAuto && snap ? (
                            <>
                                {/* Attendance & breaks */}
                                <Card className="p-6">
                                    <div className="mb-3 flex items-center justify-between">
                                        <h3 className="flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                                            <Lock className="h-3.5 w-3.5 text-slate-400" />
                                            Attendance &amp; Breaks (Read-Only System Facts)
                                        </h3>
                                    </div>
                                    {snap.attendance.length === 0 ? (
                                        <p className="text-xs text-slate-500">
                                            No attendance sessions recorded for this work date.
                                        </p>
                                    ) : (
                                        <ul className="divide-y divide-slate-100 text-xs">
                                            {snap.attendance.map((att) => (
                                                <li key={att.id} className="space-y-1 py-2.5">
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <span className="font-medium text-slate-800">
                                                            <Clock3 className="mr-1 inline h-3.5 w-3.5 text-indigo-500" />
                                                            {formatDateTime(
                                                                att.clocked_in_at,
                                                                displayTimezone,
                                                            )}{' '}
                                                            →{' '}
                                                            {att.clocked_out_at
                                                                ? formatDateTime(
                                                                      att.clocked_out_at,
                                                                      displayTimezone,
                                                                  )
                                                                : 'Open'}
                                                        </span>
                                                        <div className="flex items-center gap-1.5">
                                                            <Badge tone="neutral">
                                                                {att.work_mode.toUpperCase()}
                                                            </Badge>
                                                            <span className="font-mono text-slate-700">
                                                                {formatDuration(att.net_seconds)}
                                                            </span>
                                                        </div>
                                                    </div>
                                                    {att.corrections.length > 0 && (
                                                        <p className="text-[11px] text-amber-700">
                                                            Correction requests:{' '}
                                                            {att.corrections
                                                                .map((c) => `${c.status} (${c.correction_type})`)
                                                                .join(', ')}
                                                        </p>
                                                    )}
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </Card>

                                {/* Worked tasks & task-wise tracked duration */}
                                <Card className="p-6">
                                    <h3 className="flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                                        <Lock className="h-3.5 w-3.5 text-slate-400" />
                                        Tasks Worked On &amp; Assigned Tasks
                                    </h3>

                                    <div className="mt-4 space-y-4">
                                        <div>
                                            <p className="text-[11px] font-semibold tracking-wide text-slate-500 uppercase">
                                                Actually Worked On ({snap.worked_tasks.length})
                                            </p>
                                            {snap.worked_tasks.length === 0 ? (
                                                <p className="mt-1 text-xs text-slate-500">
                                                    No task timer, status change, or comment
                                                    activity recorded on this date.
                                                </p>
                                            ) : (
                                                <ul className="mt-2 divide-y divide-slate-100 text-xs">
                                                    {snap.worked_tasks.map((task) => (
                                                        <li
                                                            key={task.task_id}
                                                            className="flex flex-wrap items-center justify-between gap-2 py-2"
                                                        >
                                                            <div>
                                                                <Link
                                                                    href={`/tasks/${task.task_id}`}
                                                                    className="font-medium text-indigo-600 hover:underline"
                                                                >
                                                                    [{task.project_code}]{' '}
                                                                    {task.title}
                                                                </Link>
                                                                <span className="ml-2 text-[11px] text-slate-500 capitalize">
                                                                    {task.status.replaceAll(
                                                                        '_',
                                                                        ' ',
                                                                    )}
                                                                </span>
                                                                {task.has_incomplete_timer && (
                                                                    <span className="ml-2">
                                                                        <Badge tone="warning">
                                                                            Incomplete timer
                                                                        </Badge>
                                                                    </span>
                                                                )}
                                                            </div>
                                                            <span className="font-mono font-medium text-slate-900">
                                                                {formatDuration(
                                                                    task.tracked_seconds,
                                                                )}
                                                            </span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}
                                        </div>

                                        <div className="border-t border-slate-100 pt-3">
                                            <p className="text-[11px] font-semibold tracking-wide text-slate-500 uppercase">
                                                Assigned Tasks ({snap.assigned_tasks.length})
                                            </p>
                                            {snap.assigned_tasks.length === 0 ? (
                                                <p className="mt-1 text-xs text-slate-500">
                                                    No active task assignments.
                                                </p>
                                            ) : (
                                                <div className="mt-2 flex flex-wrap gap-1.5">
                                                    {snap.assigned_tasks.map((t) => (
                                                        <Badge
                                                            key={t.task_id}
                                                            tone={
                                                                t.assigned_on_date
                                                                    ? 'info'
                                                                    : 'neutral'
                                                            }
                                                        >
                                                            [{t.project_code}] {t.title}
                                                            {t.assigned_on_date ? ' (new)' : ''}
                                                        </Badge>
                                                    ))}
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                </Card>

                                {/* Activity Timeline */}
                                <Card className="p-6">
                                    <h3 className="flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                                        <Lock className="h-3.5 w-3.5 text-slate-400" />
                                        Activity Timeline ({snap.timeline.length})
                                    </h3>
                                    {snap.timeline.length === 0 ? (
                                        <p className="mt-2 text-xs text-slate-500">
                                            No chronological activity recorded for this work date.
                                        </p>
                                    ) : (
                                        <ul className="mt-3 space-y-2.5 border-l-2 border-slate-200 pl-4 text-xs">
                                            {snap.timeline.map((event, idx) => (
                                                <li key={`${event.event}-${idx}`}>
                                                    <p className="font-medium text-slate-800">
                                                        {event.title}
                                                    </p>
                                                    <p className="text-[11px] text-slate-400">
                                                        {formatDateTime(
                                                            event.occurred_at,
                                                            displayTimezone,
                                                        )}{' '}
                                                        IST &middot; {event.category}
                                                    </p>
                                                    {event.detail && (
                                                        <p className="mt-0.5 text-slate-600">
                                                            {event.detail}
                                                        </p>
                                                    )}
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </Card>
                            </>
                        ) : (
                            <Card className="p-6">
                                <div className="space-y-4 text-sm">
                                    {[
                                        ['Completed Work', report.completed_work],
                                        ['Work in Progress', report.work_in_progress],
                                        ['Pending Work', report.pending_work],
                                        ['Blockers', report.blockers],
                                        ['Additional Notes', report.notes],
                                    ].map(([label, text]) => (
                                        <div key={label}>
                                            <h3 className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                                {label}
                                            </h3>
                                            <p className="mt-1 whitespace-pre-wrap text-slate-800">
                                                {text || '—'}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            </Card>
                        )}

                        {/* Employee Explanations (editable only by employee while report is editable) */}
                        <Card className="p-6">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Employee Review &amp; Explanations
                            </h3>
                            <p className="mt-1 text-xs text-slate-500">
                                These notes are stored separately from system-collected facts and
                                are preserved across automatic report updates.
                            </p>

                            {canEdit && isAuto ? (
                                <form onSubmit={handleSaveEmployeeNotes} className="mt-4 space-y-4">
                                    <div>
                                        <Label htmlFor="employee_explanation">
                                            Work explanation / summary
                                        </Label>
                                        <textarea
                                            id="employee_explanation"
                                            rows={3}
                                            value={employeeReviewForm.data.employee_explanation}
                                            onChange={(e) =>
                                                employeeReviewForm.setData(
                                                    'employee_explanation',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Explain meetings, reviews, or untracked work..."
                                            className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                                        />
                                        <InputError
                                            message={employeeReviewForm.errors.employee_explanation}
                                        />
                                    </div>
                                    <div>
                                        <Label htmlFor="blockers">Blockers</Label>
                                        <textarea
                                            id="blockers"
                                            rows={2}
                                            value={employeeReviewForm.data.blockers}
                                            onChange={(e) =>
                                                employeeReviewForm.setData(
                                                    'blockers',
                                                    e.target.value,
                                                )
                                            }
                                            className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                                        />
                                    </div>
                                    <div>
                                        <Label htmlFor="correction_request_note">
                                            Correction request (if recorded facts need adjustment)
                                        </Label>
                                        <textarea
                                            id="correction_request_note"
                                            rows={2}
                                            value={employeeReviewForm.data.correction_request_note}
                                            onChange={(e) =>
                                                employeeReviewForm.setData(
                                                    'correction_request_note',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Describe any missed punch or timer discrepancy..."
                                            className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                                        />
                                    </div>
                                    <div>
                                        <Label htmlFor="notes">Additional clarification notes</Label>
                                        <textarea
                                            id="notes"
                                            rows={2}
                                            value={employeeReviewForm.data.notes}
                                            onChange={(e) =>
                                                employeeReviewForm.setData('notes', e.target.value)
                                            }
                                            className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                                        />
                                    </div>
                                    <div className="flex justify-end">
                                        <Button
                                            type="submit"
                                            variant="secondary"
                                            size="sm"
                                            disabled={employeeReviewForm.processing}
                                        >
                                            {employeeReviewForm.processing
                                                ? 'Saving...'
                                                : 'Save Review Notes'}
                                        </Button>
                                    </div>
                                </form>
                            ) : (
                                <div className="mt-4 space-y-3 text-sm">
                                    {[
                                        ['Explanation', report.employee_explanation],
                                        ['Blockers', report.blockers],
                                        ['Correction Request', report.correction_request_note],
                                        ['Additional Notes', report.notes],
                                    ].map(([label, text]) => (
                                        <div key={label}>
                                            <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                                {label}
                                            </p>
                                            <p className="mt-0.5 whitespace-pre-wrap text-slate-800">
                                                {text || '—'}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </Card>
                    </div>

                    <div className="space-y-6">
                        {canReview && (
                            <Card className="p-5">
                                <h3 className="text-sm font-semibold text-slate-900">
                                    Manager Review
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
                                            Clarify
                                        </Button>
                                    </div>
                                    <div>
                                        <Label htmlFor="decision_note" className="text-xs">
                                            Review remarks{' '}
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
                                        {reviewForm.processing ? 'Saving...' : 'Submit Decision'}
                                    </Button>
                                </form>
                            </Card>
                        )}

                        {!isAuto && (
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
                        )}

                        <Card className="p-5">
                            <h3 className="text-sm font-semibold text-slate-900">Review History</h3>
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
                                            <p className="font-medium text-slate-900 capitalize">
                                                {entry.status.replaceAll('_', ' ')}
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
