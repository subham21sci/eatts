import { Link, router, usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateTime } from '@/lib/datetime';
import type { AuditLogItem, ManagerOption, Paginated, SharedProps } from '@/types';

interface AuditLogsIndexProps {
    logs: Paginated<AuditLogItem>;
    actors: ManagerOption[];
    modules: string[];
    filters: {
        event: string;
        actor_id: string;
        module: string;
        from: string;
        to: string;
    };
}

export default function AuditLogsIndex({
    logs,
    actors,
    modules,
    filters,
}: AuditLogsIndexProps) {
    const { props } = usePage<SharedProps>();
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const [eventFilter, setEventFilter] = useState(filters.event);
    const [actorId, setActorId] = useState(filters.actor_id);
    const [module, setModule] = useState(filters.module);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/audit-logs',
            { event: eventFilter, actor_id: actorId, module, from, to },
            { preserveState: true, replace: true },
        );
    };

    const handleReset = () => {
        setEventFilter('');
        setActorId('');
        setModule('');
        setFrom('');
        setTo('');
        router.get('/audit-logs', {}, { replace: true });
    };

    return (
        <AppLayout title="Audit History">
            <div className="space-y-5">
                <p className="text-sm text-slate-500">
                    Append-only record of application, security, and administrative actions. Stored
                    in UTC and displayed in {displayTimezone}. Sensitive fields are redacted
                    automatically before logging.
                </p>

                <Card className="p-4">
                    <form
                        onSubmit={handleFilter}
                        className="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-end"
                    >
                        <div className="md:col-span-3">
                            <Label htmlFor="event" className="text-xs">
                                Action / Event
                            </Label>
                            <div className="relative mt-1">
                                <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                                <Input
                                    id="event"
                                    value={eventFilter}
                                    onChange={(e) => setEventFilter(e.target.value)}
                                    placeholder="e.g. daily_report."
                                    className="pl-9"
                                />
                            </div>
                        </div>
                        <div className="md:col-span-3">
                            <Label htmlFor="actor_id" className="text-xs">
                                User / Actor
                            </Label>
                            <select
                                id="actor_id"
                                value={actorId}
                                onChange={(e) => setActorId(e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-700"
                            >
                                <option value="">All users</option>
                                {actors.map((a) => (
                                    <option key={a.id} value={a.id}>
                                        {a.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="md:col-span-2">
                            <Label htmlFor="module" className="text-xs">
                                Module / Entity
                            </Label>
                            <select
                                id="module"
                                value={module}
                                onChange={(e) => setModule(e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-700"
                            >
                                <option value="">All modules</option>
                                {modules.map((m) => (
                                    <option key={m} value={m}>
                                        {m}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="md:col-span-2">
                            <Label htmlFor="from" className="text-xs">
                                From (IST)
                            </Label>
                            <Input
                                id="from"
                                type="date"
                                value={from}
                                onChange={(e) => setFrom(e.target.value)}
                                className="mt-1"
                            />
                        </div>
                        <div className="md:col-span-2">
                            <Label htmlFor="to" className="text-xs">
                                To (IST)
                            </Label>
                            <Input
                                id="to"
                                type="date"
                                value={to}
                                onChange={(e) => setTo(e.target.value)}
                                className="mt-1"
                            />
                        </div>
                        <div className="flex gap-2 md:col-span-12 md:justify-end">
                            <Button type="submit" size="sm">
                                Filter
                            </Button>
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                onClick={handleReset}
                            >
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
                                    <th className="px-4 py-3">Action</th>
                                    <th className="px-4 py-3">Actor</th>
                                    <th className="px-4 py-3">Entity / ID</th>
                                    <th className="px-4 py-3">Before</th>
                                    <th className="px-4 py-3">After</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {logs.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-4 py-10 text-center text-sm text-slate-500"
                                        >
                                            No audit events match the selected filters.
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
                                            <td className="whitespace-nowrap px-4 py-3 text-xs">
                                                {log.actor ? (
                                                    <div>
                                                        <div className="font-medium text-slate-900">
                                                            {log.actor.name}
                                                        </div>
                                                        <div className="text-slate-500">
                                                            {log.actor.email}
                                                        </div>
                                                    </div>
                                                ) : (
                                                    <span className="text-slate-400">
                                                        System / Guest
                                                    </span>
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-600">
                                                {log.auditable_type
                                                    ? `${log.auditable_type} #${log.auditable_id}`
                                                    : '—'}
                                            </td>
                                            <td className="max-w-[220px] px-4 py-3 font-mono text-[11px] text-slate-500">
                                                {log.old_values ? (
                                                    <pre className="whitespace-pre-wrap break-all">
                                                        {JSON.stringify(log.old_values, null, 2)}
                                                    </pre>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                            <td className="max-w-[220px] px-4 py-3 font-mono text-[11px] text-slate-700">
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
