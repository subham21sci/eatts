import { Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime, formatDuration } from '@/lib/datetime';
import type {
    AttendanceEventItem,
    AttendanceStatus,
    BreakItem,
    CorrectionItem,
    CorrectionType,
    SelectOption,
    SharedProps,
    WorkMode,
} from '@/types';

interface AttendanceShowProps {
    session: {
        id: number;
        work_date: string;
        work_mode: WorkMode;
        status: AttendanceStatus;
        clocked_in_at: string;
        clocked_out_at: string | null;
        total_break_seconds: number;
        net_work_seconds: number;
        employee: {
            id: number;
            employee_code: string;
            name: string;
            email: string;
            department: string | null;
        };
        breaks: BreakItem[];
        events: AttendanceEventItem[];
        correction_requests: CorrectionItem[];
    };
    canRequestCorrection: boolean;
    correctionTypes: SelectOption<CorrectionType>[];
    workModes: SelectOption<WorkMode>[];
}

export default function AttendanceShow({
    session,
    canRequestCorrection,
    correctionTypes,
    workModes,
}: AttendanceShowProps) {
    const { props } = usePage<SharedProps>();
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const [showModal, setShowModal] = useState(false);

    const form = useForm({
        correction_type: 'clock_out' as CorrectionType,
        requested_clock_in_at: '',
        requested_clock_out_at: '',
        requested_work_mode: '' as '' | WorkMode,
        reason: '',
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(`/attendance/${session.id}/corrections`, {
            onSuccess: () => {
                setShowModal(false);
                form.reset();
            },
        });
    };

    return (
        <AppLayout title={`Attendance — ${formatDateOnly(session.work_date)}`}>
            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        href="/attendance"
                        className="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 hover:text-slate-900"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        Back to Attendance
                    </Link>

                    {canRequestCorrection && (
                        <Button variant="secondary" size="sm" onClick={() => setShowModal(true)}>
                            Request Correction
                        </Button>
                    )}
                </div>

                <Card className="p-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h2 className="text-lg font-semibold text-slate-900">
                                {session.employee.name}{' '}
                                <span className="font-mono text-xs text-slate-500">
                                    ({session.employee.employee_code})
                                </span>
                            </h2>
                            <p className="mt-0.5 text-xs text-slate-500">
                                {session.employee.department ?? 'No department'} &middot; Work Date:{' '}
                                {formatDateOnly(session.work_date)} (IST)
                            </p>
                        </div>
                        <div className="flex gap-2">
                            <Badge tone={session.work_mode === 'remote' ? 'info' : 'neutral'}>
                                <span className="capitalize">{session.work_mode}</span>
                            </Badge>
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
                        </div>
                    </div>

                    <dl className="mt-6 grid grid-cols-1 gap-4 border-t border-slate-100 pt-5 text-sm sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <dt className="text-xs text-slate-500">Clock In (IST)</dt>
                            <dd className="mt-1 font-medium text-slate-900">
                                {formatDateTime(session.clocked_in_at, displayTimezone)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-slate-500">Clock Out (IST)</dt>
                            <dd className="mt-1 font-medium text-slate-900">
                                {session.clocked_out_at
                                    ? formatDateTime(session.clocked_out_at, displayTimezone)
                                    : 'Active'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-slate-500">Total Break</dt>
                            <dd className="mt-1 font-mono font-medium text-slate-900">
                                {formatDuration(session.total_break_seconds)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-slate-500">Net Work Duration</dt>
                            <dd className="mt-1 font-mono font-semibold text-indigo-700">
                                {session.clocked_out_at
                                    ? formatDuration(session.net_work_seconds)
                                    : 'In progress'}
                            </dd>
                        </div>
                    </dl>
                </Card>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <Card className="overflow-hidden">
                        <div className="border-b border-slate-200 px-5 py-3.5">
                            <h3 className="text-sm font-semibold text-slate-900">Break History</h3>
                        </div>
                        {session.breaks.length === 0 ? (
                            <p className="px-5 py-6 text-xs text-slate-500">
                                No breaks taken during this session.
                            </p>
                        ) : (
                            <ul className="divide-y divide-slate-100 text-xs">
                                {session.breaks.map((brk) => (
                                    <li
                                        key={brk.id}
                                        className="flex items-center justify-between px-5 py-3"
                                    >
                                        <div>
                                            <p className="font-medium capitalize text-slate-900">
                                                {brk.break_type}
                                            </p>
                                            <p className="text-slate-500">
                                                {formatDateTime(brk.started_at, displayTimezone)} →{' '}
                                                {brk.ended_at
                                                    ? formatDateTime(brk.ended_at, displayTimezone)
                                                    : 'Active'}
                                            </p>
                                        </div>
                                        <span className="font-mono font-medium text-slate-700">
                                            {brk.ended_at
                                                ? formatDuration(brk.duration_seconds)
                                                : '—'}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    <Card className="overflow-hidden">
                        <div className="border-b border-slate-200 px-5 py-3.5">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Immutable Event Log
                            </h3>
                        </div>
                        <ul className="divide-y divide-slate-100 text-xs">
                            {session.events.map((event) => (
                                <li key={event.id} className="px-5 py-3">
                                    <div className="flex items-center justify-between gap-2">
                                        <Badge
                                            tone={
                                                event.event_type === 'correction_applied'
                                                    ? 'warning'
                                                    : 'neutral'
                                            }
                                        >
                                            <span className="font-mono text-[11px]">
                                                {event.event_type}
                                            </span>
                                        </Badge>
                                        <span className="text-slate-500">
                                            {formatDateTime(event.occurred_at, displayTimezone)}
                                        </span>
                                    </div>
                                    <p className="mt-1 text-slate-500">
                                        Source: <span className="capitalize">{event.source}</span>
                                        {event.actor_name ? ` · Actor: ${event.actor_name}` : ''}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </Card>
                </div>

                <Card className="overflow-hidden">
                    <div className="border-b border-slate-200 px-5 py-3.5">
                        <h3 className="text-sm font-semibold text-slate-900">
                            Correction History
                        </h3>
                    </div>
                    {session.correction_requests.length === 0 ? (
                        <p className="px-5 py-6 text-xs text-slate-500">
                            No correction requests submitted for this session.
                        </p>
                    ) : (
                        <ul className="divide-y divide-slate-100 text-xs">
                            {session.correction_requests.map((req) => (
                                <li key={req.id} className="space-y-1.5 px-5 py-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex items-center gap-2">
                                            <Badge
                                                tone={
                                                    req.status === 'approved'
                                                        ? 'success'
                                                        : req.status === 'rejected'
                                                          ? 'danger'
                                                          : 'warning'
                                                }
                                            >
                                                <span className="capitalize">{req.status}</span>
                                            </Badge>
                                            <span className="font-medium capitalize text-slate-900">
                                                {req.correction_type.replace('_', ' ')}
                                            </span>
                                        </div>
                                        <span className="text-slate-500">
                                            {formatDateTime(req.created_at, displayTimezone)}
                                        </span>
                                    </div>
                                    <p className="text-slate-600">Reason: {req.reason}</p>
                                    <p className="text-slate-500">
                                        Original:{' '}
                                        {formatDateTime(req.original_clock_in_at, displayTimezone)}{' '}
                                        →{' '}
                                        {formatDateTime(req.original_clock_out_at, displayTimezone)}{' '}
                                        ({req.original_work_mode})
                                    </p>
                                    {(req.requested_clock_in_at ||
                                        req.requested_clock_out_at ||
                                        req.requested_work_mode) && (
                                        <p className="text-indigo-700">
                                            Requested:{' '}
                                            {req.requested_clock_in_at
                                                ? formatDateTime(
                                                      req.requested_clock_in_at,
                                                      displayTimezone,
                                                  )
                                                : 'unchanged'}{' '}
                                            →{' '}
                                            {req.requested_clock_out_at
                                                ? formatDateTime(
                                                      req.requested_clock_out_at,
                                                      displayTimezone,
                                                  )
                                                : 'unchanged'}
                                            {req.requested_work_mode
                                                ? ` (${req.requested_work_mode})`
                                                : ''}
                                        </p>
                                    )}
                                    {req.decided_by && (
                                        <p className="text-slate-500">
                                            Reviewed by {req.decided_by} on{' '}
                                            {formatDateTime(req.decided_at, displayTimezone)}
                                            {req.decision_note ? ` — "${req.decision_note}"` : ''}
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>

            {showModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                    <Card className="w-full max-w-lg p-6">
                        <h3 className="text-base font-semibold text-slate-900">
                            Request Attendance Correction
                        </h3>
                        <p className="mt-1 text-xs text-slate-500">
                            Enter proposed dates/times in <strong>{displayTimezone}</strong>.
                            Original attendance events remain preserved.
                        </p>

                        <form onSubmit={handleSubmit} className="mt-4 space-y-4">
                            <div>
                                <Label htmlFor="correction_type">Correction type</Label>
                                <select
                                    id="correction_type"
                                    value={form.data.correction_type}
                                    onChange={(event) =>
                                        form.setData(
                                            'correction_type',
                                            event.target.value as CorrectionType,
                                        )
                                    }
                                    className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                                >
                                    {correctionTypes.map((type) => (
                                        <option key={type.value} value={type.value}>
                                            {type.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.correction_type} />
                            </div>

                            {(form.data.correction_type === 'clock_in' ||
                                form.data.correction_type === 'full_session') && (
                                <div>
                                    <Label htmlFor="requested_clock_in_at">
                                        Requested Clock In (IST)
                                    </Label>
                                    <Input
                                        id="requested_clock_in_at"
                                        type="datetime-local"
                                        value={form.data.requested_clock_in_at}
                                        hasError={Boolean(form.errors.requested_clock_in_at)}
                                        onChange={(event) =>
                                            form.setData(
                                                'requested_clock_in_at',
                                                event.target.value,
                                            )
                                        }
                                        className="mt-1"
                                    />
                                    <InputError message={form.errors.requested_clock_in_at} />
                                </div>
                            )}

                            {(form.data.correction_type === 'clock_out' ||
                                form.data.correction_type === 'full_session') && (
                                <div>
                                    <Label htmlFor="requested_clock_out_at">
                                        Requested Clock Out (IST)
                                    </Label>
                                    <Input
                                        id="requested_clock_out_at"
                                        type="datetime-local"
                                        value={form.data.requested_clock_out_at}
                                        hasError={Boolean(form.errors.requested_clock_out_at)}
                                        onChange={(event) =>
                                            form.setData(
                                                'requested_clock_out_at',
                                                event.target.value,
                                            )
                                        }
                                        className="mt-1"
                                    />
                                    <InputError message={form.errors.requested_clock_out_at} />
                                </div>
                            )}

                            {(form.data.correction_type === 'work_mode' ||
                                form.data.correction_type === 'full_session') && (
                                <div>
                                    <Label htmlFor="requested_work_mode">
                                        Requested Work Mode
                                    </Label>
                                    <select
                                        id="requested_work_mode"
                                        value={form.data.requested_work_mode}
                                        onChange={(event) =>
                                            form.setData(
                                                'requested_work_mode',
                                                event.target.value as '' | WorkMode,
                                            )
                                        }
                                        className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                                    >
                                        <option value="">Unchanged</option>
                                        {workModes.map((mode) => (
                                            <option key={mode.value} value={mode.value}>
                                                {mode.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={form.errors.requested_work_mode} />
                                </div>
                            )}

                            <div>
                                <Label htmlFor="reason">Reason</Label>
                                <textarea
                                    id="reason"
                                    rows={3}
                                    required
                                    value={form.data.reason}
                                    onChange={(event) => form.setData('reason', event.target.value)}
                                    placeholder="Explain why this correction is needed..."
                                    className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                                />
                                <InputError message={form.errors.reason} />
                            </div>

                            <div className="flex justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() => setShowModal(false)}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={form.processing}>
                                    {form.processing ? 'Submitting...' : 'Submit Request'}
                                </Button>
                            </div>
                        </form>
                    </Card>
                </div>
            )}
        </AppLayout>
    );
}
