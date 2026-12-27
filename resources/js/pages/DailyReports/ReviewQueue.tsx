import { Link, router, usePage } from '@inertiajs/react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime } from '@/lib/datetime';
import type { DailyReportListItem, Paginated, SharedProps } from '@/types';

interface ReviewQueueProps {
    reports: Paginated<DailyReportListItem>;
    filters: { status: string };
}

export default function DailyReportReviewQueue({ reports, filters }: ReviewQueueProps) {
    const { props } = usePage<SharedProps>();
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const setStatus = (status: string) => {
        router.get('/daily-reports/reviews', { status }, { preserveState: true, replace: true });
    };

    return (
        <AppLayout title="Report Reviews">
            <div className="space-y-5">
                <div className="flex flex-wrap gap-2">
                    {[
                        ['reviewable', 'Needs Review'],
                        ['submitted', 'Submitted'],
                        ['under_manager_review', 'Under Review'],
                        ['clarification_requested', 'Clarification'],
                        ['approved', 'Approved'],
                        ['generated', 'Generated (Not Submitted)'],
                        ['', 'All'],
                    ].map(([key, label]) => (
                        <Button
                            key={key || 'all'}
                            size="sm"
                            variant={filters.status === key ? 'primary' : 'secondary'}
                            onClick={() => setStatus(key)}
                        >
                            {label}
                        </Button>
                    ))}
                </div>

                <Card className="overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead className="bg-slate-50 text-xs font-medium uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Employee</th>
                                    <th className="px-4 py-3">Work Date</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3">Submitted (IST)</th>
                                    <th className="px-4 py-3">Tasks</th>
                                    <th className="px-4 py-3 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {reports.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-4 py-10 text-center text-sm text-slate-500"
                                        >
                                            No daily reports match this filter.
                                        </td>
                                    </tr>
                                ) : (
                                    reports.data.map((report) => (
                                        <tr key={report.id} className="hover:bg-slate-50/70">
                                            <td className="px-4 py-3">
                                                <div className="font-medium text-slate-900">
                                                    {report.employee_name}
                                                </div>
                                                <div className="font-mono text-xs text-slate-500">
                                                    {report.employee_code}
                                                </div>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-700">
                                                {formatDateOnly(report.work_date)}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge
                                                    tone={
                                                        report.status === 'approved'
                                                            ? 'success'
                                                            : report.status === 'submitted'
                                                              ? 'info'
                                                              : 'warning'
                                                    }
                                                >
                                                    <span className="capitalize">
                                                        {report.status.replaceAll('_', ' ')}
                                                    </span>
                                                </Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {formatDateTime(
                                                    report.submitted_at,
                                                    displayTimezone,
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {report.tasks_count}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-right">
                                                <Link
                                                    href={`/daily-reports/${report.id}`}
                                                    className="text-xs font-medium text-indigo-600 hover:text-indigo-500"
                                                >
                                                    {report.can_review ? 'Review' : 'View'}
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
