import { Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, RefreshCw } from 'lucide-react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime, formatDuration } from '@/lib/datetime';
import type { DailyReportListItem, DailyReportStatus, Paginated, SharedProps } from '@/types';

interface DailyReportsIndexProps {
    reports: Paginated<DailyReportListItem>;
    todayWorkDate: string;
}

function reportTone(status: DailyReportStatus) {
    if (status === 'approved') return 'success';
    if (status === 'submitted' || status === 'under_manager_review') return 'info';
    if (status === 'clarification_requested' || status === 'changes_requested') return 'warning';
    return 'neutral';
}

export default function DailyReportsIndex({ reports, todayWorkDate }: DailyReportsIndexProps) {
    const { props } = usePage<SharedProps>();
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const handleOpenToday = () => {
        router.post('/daily-reports/generate', { work_date: todayWorkDate });
    };

    return (
        <AppLayout title="Daily Work Reports">
            <div className="space-y-5">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <p className="text-sm text-slate-500">
                        Reports are generated automatically from your attendance, breaks, task
                        timers, status changes, and comments. Open a report to review facts and add
                        explanations.
                    </p>
                    <Button onClick={handleOpenToday}>
                        <RefreshCw className="h-4 w-4" />
                        Open Today&apos;s Report
                    </Button>
                </div>

                <Card className="overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead className="bg-slate-50 text-xs font-medium tracking-wide text-slate-500 uppercase">
                                <tr>
                                    <th className="px-4 py-3">Work Date</th>
                                    <th className="px-4 py-3">Source</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3">Worked Tasks</th>
                                    <th className="px-4 py-3">Tracked</th>
                                    <th className="px-4 py-3">Submitted (IST)</th>
                                    <th className="px-4 py-3 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {reports.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-10 text-center text-sm text-slate-500"
                                        >
                                            No daily work reports yet. Click &ldquo;Open
                                            Today&apos;s Report&rdquo; to generate one from your
                                            recorded activity.
                                        </td>
                                    </tr>
                                ) : (
                                    reports.data.map((report) => (
                                        <tr key={report.id} className="hover:bg-slate-50/70">
                                            <td className="px-4 py-3 font-medium whitespace-nowrap text-slate-900">
                                                <div className="flex items-center gap-1.5">
                                                    <span>{formatDateOnly(report.work_date)}</span>
                                                    {report.has_incomplete_timer && (
                                                        <span title="Incomplete timer warning">
                                                            <AlertTriangle className="h-3.5 w-3.5 text-amber-500" />
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <Badge
                                                    tone={
                                                        report.source_mode === 'auto'
                                                            ? 'info'
                                                            : 'neutral'
                                                    }
                                                >
                                                    {report.source_mode === 'auto'
                                                        ? `Auto v${report.generation_version ?? 1}`
                                                        : 'Legacy'}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <Badge tone={reportTone(report.status)}>
                                                    <span className="capitalize">
                                                        {report.status.replaceAll('_', ' ')}
                                                    </span>
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-xs whitespace-nowrap text-slate-600">
                                                {report.tasks_count}
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs whitespace-nowrap text-slate-700">
                                                {report.source_mode === 'auto'
                                                    ? formatDuration(
                                                          report.daily_tracked_seconds ?? 0,
                                                      )
                                                    : '—'}
                                            </td>
                                            <td className="px-4 py-3 text-xs whitespace-nowrap text-slate-600">
                                                {report.submitted_at
                                                    ? formatDateTime(
                                                          report.submitted_at,
                                                          displayTimezone,
                                                      )
                                                    : '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right whitespace-nowrap">
                                                <Link
                                                    href={`/daily-reports/${report.id}`}
                                                    className="text-xs font-medium text-indigo-600 hover:text-indigo-500"
                                                >
                                                    {report.is_editable ? 'Review & Submit' : 'View'}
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
