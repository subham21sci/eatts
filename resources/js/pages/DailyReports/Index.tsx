import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime } from '@/lib/datetime';
import type { DailyReportListItem, DailyReportStatus, Paginated, SharedProps } from '@/types';

interface DailyReportsIndexProps {
    reports: Paginated<DailyReportListItem>;
    todayWorkDate: string;
}

function reportTone(status: DailyReportStatus) {
    if (status === 'approved') return 'success';
    if (status === 'submitted') return 'info';
    if (status === 'changes_requested') return 'warning';
    return 'neutral';
}

export default function DailyReportsIndex({ reports, todayWorkDate }: DailyReportsIndexProps) {
    const { props } = usePage<SharedProps>();
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    return (
        <AppLayout title="Daily Work Reports">
            <div className="space-y-5">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <p className="text-sm text-slate-500">
                        One report per work date. Non-task activities (meetings, discussions,
                        training) may be included without a task timer.
                    </p>
                    <Link href={`/daily-reports/create?work_date=${todayWorkDate}`}>
                        <Button>
                            <Plus className="h-4 w-4" />
                            New Report
                        </Button>
                    </Link>
                </div>

                <Card className="overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead className="bg-slate-50 text-xs font-medium uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Work Date</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3">Linked Tasks</th>
                                    <th className="px-4 py-3">Submitted (IST)</th>
                                    <th className="px-4 py-3">Reviewer</th>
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
                                            No daily work reports yet.
                                        </td>
                                    </tr>
                                ) : (
                                    reports.data.map((report) => (
                                        <tr key={report.id} className="hover:bg-slate-50/70">
                                            <td className="whitespace-nowrap px-4 py-3 font-medium text-slate-900">
                                                {formatDateOnly(report.work_date)}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge tone={reportTone(report.status)}>
                                                    <span className="capitalize">
                                                        {report.status.replace('_', ' ')}
                                                    </span>
                                                </Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {report.tasks_count}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {report.submitted_at
                                                    ? formatDateTime(
                                                          report.submitted_at,
                                                          displayTimezone,
                                                      )
                                                    : '—'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {report.reviewed_by ?? '—'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-right">
                                                <Link
                                                    href={`/daily-reports/${report.id}`}
                                                    className="text-xs font-medium text-indigo-600 hover:text-indigo-500"
                                                >
                                                    {report.is_editable ? 'Edit / View' : 'View'}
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
