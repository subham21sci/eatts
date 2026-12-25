import { Link, router, usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateTime } from '@/lib/datetime';
import type { AuditLogItem, Paginated, SharedProps } from '@/types';

interface AuditLogsIndexProps {
    logs: Paginated<AuditLogItem>;
    filters: {
        event: string;
    };
}

export default function AuditLogsIndex({ logs, filters }: AuditLogsIndexProps) {
    const { props } = usePage<SharedProps>();
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const [eventFilter, setEventFilter] = useState(filters.event);

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/audit-logs', { event: eventFilter }, { preserveState: true, replace: true });
    };

    const handleReset = () => {
        setEventFilter('');
        router.get('/audit-logs', {}, { replace: true });
    };

    return (
        <AppLayout title="Audit Logs">
            <div className="space-y-5">
                <p className="text-sm text-slate-500">
                    Append-only record of security and administrative events. Timestamps are stored
                    in UTC and displayed in {displayTimezone}.
                </p>

                <Card className="p-4">
                    <form onSubmit={handleFilter} className="flex flex-col gap-3 sm:flex-row">
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                            <Input
                                value={eventFilter}
                                onChange={(event) => setEventFilter(event.target.value)}
                                placeholder="Filter by event name (e.g. employee.created, auth.login)..."
                                className="pl-9"
                            />
                        </div>
                        <div className="flex gap-2">
                            <Button type="submit">Filter</Button>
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
                                    <th className="px-4 py-3">Timestamp (IST)</th>
                                    <th className="px-4 py-3">Event</th>
                                    <th className="px-4 py-3">Actor</th>
                                    <th className="px-4 py-3">Target</th>
                                    <th className="px-4 py-3">IP</th>
                                    <th className="px-4 py-3">Changes</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {logs.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-4 py-10 text-center text-sm text-slate-500"
                                        >
                                            No audit logs recorded yet.
                                        </td>
                                    </tr>
                                ) : (
                                    logs.data.map((log) => (
                                        <tr key={log.id} className="align-top hover:bg-slate-50/70">
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {formatDateTime(log.created_at, displayTimezone)}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge tone="neutral">
                                                    <span className="font-mono text-[11px]">
                                                        {log.event}
                                                    </span>
                                                </Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                {log.actor ? (
                                                    <div>
                                                        <div className="font-medium text-slate-900">
                                                            {log.actor.name}
                                                        </div>
                                                        <div className="text-xs text-slate-500">
                                                            {log.actor.email}
                                                        </div>
                                                    </div>
                                                ) : (
                                                    <span className="text-xs text-slate-400">
                                                        System / Guest
                                                    </span>
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {log.auditable_type
                                                    ? `${log.auditable_type} #${log.auditable_id}`
                                                    : '—'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-500">
                                                {log.ip_address ?? '—'}
                                            </td>
                                            <td className="max-w-xs px-4 py-3 font-mono text-[11px] text-slate-600">
                                                {log.new_values ? (
                                                    <pre className="whitespace-pre-wrap break-all">
                                                        {JSON.stringify(log.new_values, null, 2)}
                                                    </pre>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {logs.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-end gap-1 border-t border-slate-200 px-4 py-3">
                            {logs.links.map((link, index) => (
                                <Link
                                    key={`${link.label}-${index}`}
                                    href={link.url ?? '#'}
                                    preserveScroll
                                    className={`rounded-md px-3 py-1.5 text-xs font-medium ${
                                        link.active
                                            ? 'bg-indigo-600 text-white'
                                            : link.url
                                              ? 'text-slate-600 hover:bg-slate-100'
                                              : 'pointer-events-none text-slate-300'
                                    }`}
                                >
                                    {link.label
                                        .replace('&laquo; Previous', 'Previous')
                                        .replace('Next &raquo;', 'Next')}
                                </Link>
                            ))}
                        </div>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
