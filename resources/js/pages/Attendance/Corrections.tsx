import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime } from '@/lib/datetime';
import type { CorrectionItem, Paginated, SharedProps } from '@/types';

interface CorrectionsPageProps {
    corrections: Paginated<CorrectionItem>;
    filters: {
        status: string;
    };
}

export default function CorrectionsPage({ corrections, filters }: CorrectionsPageProps) {
    const { props } = usePage<SharedProps>();
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const [activeDecision, setActiveDecision] = useState<{
        item: CorrectionItem;
        decision: 'approved' | 'rejected';
    } | null>(null);

    const form = useForm({
        decision: 'approved' as 'approved' | 'rejected',
        decision_note: '',
    });

    const openDecision = (item: CorrectionItem, decision: 'approved' | 'rejected') => {
        setActiveDecision({ item, decision });
        form.setData({ decision, decision_note: '' });
        form.clearErrors();
    };

    const submitDecision = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!activeDecision) {
            return;
        }

        form.post(`/attendance/corrections/${activeDecision.item.id}/decide`, {
            onSuccess: () => setActiveDecision(null),
        });
    };

    const setStatusFilter = (status: string) => {
        router.get('/attendance/corrections', { status }, { preserveState: true, replace: true });
    };

    return (
        <AppLayout title="Attendance Corrections">
            <div className="space-y-5">
                <div className="flex flex-wrap gap-2">
                    {['pending', 'approved', 'rejected', ''].map((tab) => {
                        const active = filters.status === tab;

                        return (
                            <Button
                                key={tab || 'all'}
                                size="sm"
                                variant={active ? 'primary' : 'secondary'}
                                onClick={() => setStatusFilter(tab)}
                            >
                                <span className="capitalize">{tab || 'All'}</span>
                            </Button>
                        );
                    })}
                </div>

                <Card className="overflow-hidden">
                    <div className="divide-y divide-slate-100">
                        {corrections.data.length === 0 ? (
                            <p className="px-6 py-10 text-center text-sm text-slate-500">
                                No correction requests found for this status.
                            </p>
                        ) : (
                            corrections.data.map((req) => (
                                <div key={req.id} className="space-y-2 p-5 text-sm">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-semibold text-slate-900">
                                                    {req.employee_name}
                                                </span>
                                                <span className="font-mono text-xs text-slate-500">
                                                    ({req.employee_code})
                                                </span>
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
                                            </div>
                                            <p className="mt-0.5 text-xs text-slate-500">
                                                Work date: {formatDateOnly(req.work_date)} &middot;
                                                Type:{' '}
                                                <span className="capitalize">
                                                    {req.correction_type.replace('_', ' ')}
                                                </span>
                                            </p>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-2">
                                            {req.attendance_session_id && (
                                                <Link
                                                    href={`/attendance/${req.attendance_session_id}`}
                                                    className="text-xs font-medium text-indigo-600 hover:text-indigo-500"
                                                >
                                                    View session
                                                </Link>
                                            )}
                                            {req.can_review && (
                                                <>
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            openDecision(req, 'approved')
                                                        }
                                                    >
                                                        <Check className="h-3.5 w-3.5" />
                                                        Approve
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="danger"
                                                        onClick={() =>
                                                            openDecision(req, 'rejected')
                                                        }
                                                    >
                                                        <X className="h-3.5 w-3.5" />
                                                        Reject
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </div>

                                    <p className="text-xs text-slate-700">
                                        <span className="font-medium">Reason:</span> {req.reason}
                                    </p>

                                    <div className="grid grid-cols-1 gap-2 rounded-lg bg-slate-50 p-3 text-xs sm:grid-cols-2">
                                        <div>
                                            <span className="font-medium text-slate-500">
                                                Original (IST):
                                            </span>{' '}
                                            {formatDateTime(
                                                req.original_clock_in_at,
                                                displayTimezone,
                                            )}{' '}
                                            →{' '}
                                            {formatDateTime(
                                                req.original_clock_out_at,
                                                displayTimezone,
                                            )}{' '}
                                            ({req.original_work_mode})
                                        </div>
                                        <div>
                                            <span className="font-medium text-indigo-600">
                                                Requested (IST):
                                            </span>{' '}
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
                                        </div>
                                    </div>

                                    {req.decided_by && (
                                        <p className="text-xs text-slate-500">
                                            Reviewed by {req.decided_by} on{' '}
                                            {formatDateTime(req.decided_at, displayTimezone)}
                                            {req.decision_note ? ` — "${req.decision_note}"` : ''}
                                        </p>
                                    )}
                                </div>
                            ))
                        )}
                    </div>
                </Card>
            </div>

            {activeDecision && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                    <Card className="w-full max-w-md p-6">
                        <h3 className="text-base font-semibold capitalize text-slate-900">
                            {activeDecision.decision === 'approved' ? 'Approve' : 'Reject'}{' '}
                            Correction Request
                        </h3>
                        <p className="mt-1 text-xs text-slate-500">
                            {activeDecision.item.employee_name} &middot;{' '}
                            {formatDateOnly(activeDecision.item.work_date)}. Original event rows
                            remain immutable.
                        </p>

                        <form onSubmit={submitDecision} className="mt-4 space-y-4">
                            <div>
                                <Label htmlFor="decision_note">Review note (optional)</Label>
                                <textarea
                                    id="decision_note"
                                    rows={3}
                                    value={form.data.decision_note}
                                    onChange={(event) =>
                                        form.setData('decision_note', event.target.value)
                                    }
                                    className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                                />
                                <InputError message={form.errors.decision_note} />
                            </div>
                            <div className="flex justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() => setActiveDecision(null)}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    variant={
                                        activeDecision.decision === 'approved'
                                            ? 'primary'
                                            : 'danger'
                                    }
                                    disabled={form.processing}
                                >
                                    {form.processing
                                        ? 'Saving...'
                                        : activeDecision.decision === 'approved'
                                          ? 'Confirm Approval'
                                          : 'Confirm Rejection'}
                                </Button>
                            </div>
                        </form>
                    </Card>
                </div>
            )}
        </AppLayout>
    );
}
