import { Link, router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateTime } from '@/lib/datetime';
import type { AuditLogItem, Paginated, SelectOption } from '@/types';

interface AccessHistoryIndexProps {
    logs: Paginated<AuditLogItem>;
    actors: SelectOption[];
    eventOptions: string[];
    entityOptions: string[];
    filters: {
        event: string;
        actor_id: string;
        entity: string;
        from: string;
        to: string;
    };
}

function eventTone(event: string): 'info' | 'success' | 'warning' | 'danger' | 'neutral' {
    if (event.endsWith('.created') || event.endsWith('.reactivated') || event.includes('bootstrapped')) {
        return 'success';
    }
    if (event.endsWith('.deactivated')) {
        return 'danger';
    }
    if (event.includes('permissions') || event.includes('roles')) {
        return 'info';
    }
    if (event.endsWith('.updated')) {
        return 'warning';
    }
    return 'neutral';
}

export default function AccessHistoryIndex({
    logs,
    actors,
    eventOptions,
    entityOptions,
    filters,
}: AccessHistoryIndexProps) {
    const [event, setEvent] = useState(filters.event);
    const [actorId, setActorId] = useState(filters.actor_id);
    const [entity, setEntity] = useState(filters.entity);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);

    const handleFilter = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        router.get(
            '/access-control/history',
            { event, actor_id: actorId, entity, from, to },
            { preserveState: true, replace: true },
        );
    };

    const handleReset = () => {
        setEvent('');
        setActorId('');
        setEntity('');
        setFrom('');
        setTo('');
        router.get('/access-control/history', {}, { replace: true });
    };

    return (
        <AppLayout title="Access History">
            <div className="space-y-5">
                <p className="text-sm text-slate-500">
                    Append-only audit trail for role, permission, and user access changes. Showing{' '}
                    {logs.from ?? 0}–{logs.to ?? 0} of {logs.total} events.
                </p>

                <Card className="p-4">
                    <form
                        onSubmit={handleFilter}
                        className="grid grid-cols-1 gap-3 md:grid-cols-12"
                    >
                        <div className="md:col-span-3">
                            <select
                                value={event}
                                onChange={(e) => setEvent(e.target.value)}
                                aria-label="Filter by action"
                                className="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                <option value="">All access events</option>
                                {eventOptions.map((opt) => (
                                    <option key={opt} value={opt}>
                                        {opt}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div className="md:col-span-3">
                            <select
                                value={actorId}
                                onChange={(e) => setActorId(e.target.value)}
                                aria-label="Filter by actor"
                                className="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                <option value="">All actors</option>
                                {actors.map((actor) => (
                                    <option key={actor.value} value={actor.value}>
                                        {actor.label}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div className="md:col-span-2">
                            <select
                                value={entity}
                                onChange={(e) => setEntity(e.target.value)}
                                aria-label="Filter by entity"
                                className="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                <option value="">All entities</option>
                                {entityOptions.map((opt) => (
                                    <option key={opt} value={opt}>
                                        {opt}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div className="md:col-span-2">
                            <Input
                                type="date"
                                value={from}
                                onChange={(e) => setFrom(e.target.value)}
                                aria-label="From date"
                            />
                        </div>

                        <div className="md:col-span-2">
                            <Input
                                type="date"
                                value={to}
                                onChange={(e) => setTo(e.target.value)}
                                aria-label="To date"
                            />
                        </div>

                        <div className="flex gap-2 md:col-span-12 md:justify-end">
                            <Button type="submit" size="sm">
                                Filter
                            </Button>
                            <Button type="button" variant="secondary" size="sm" onClick={handleReset}>
                                Reset
                            </Button>
                        </div>
                    </form>
                </Card>

                <Card className="overflow-hidden">
                    {logs.data.length === 0 ? (
                        <p className="px-6 py-12 text-center text-sm text-slate-500">
                            No access-control audit events match the current filters.
                        </p>
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {logs.data.map((log) => (
                                <li key={log.id} className="space-y-2 px-5 py-4 text-sm">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Badge tone={eventTone(log.event)}>{log.event}</Badge>
                                            {log.auditable_type && (
                                                <span className="font-mono text-xs text-slate-500">
                                                    {log.auditable_type}
                                                    {log.auditable_id !== null
                                                        ? ` #${log.auditable_id}`
                                                        : ''}
                                                </span>
                                            )}
                                            <span className="text-xs text-slate-500">
                                                by{' '}
                                                {log.actor
                                                    ? `${log.actor.name} (${log.actor.email})`
                                                    : 'System CLI'}
                                            </span>
                                        </div>
                                        <span className="text-xs text-slate-400">
                                            {log.created_at
                                                ? `${formatDateTime(log.created_at)} IST`
                                                : '—'}
                                            {log.ip_address ? ` · ${log.ip_address}` : ''}
                                        </span>
                                    </div>

                                    {(log.old_values || log.new_values) && (
                                        <div className="grid grid-cols-1 gap-2 rounded-lg bg-slate-50 p-3 font-mono text-[11px] text-slate-600 md:grid-cols-2">
                                            <div className="break-words">
                                                <span className="font-semibold text-slate-500">
                                                    Before:{' '}
                                                </span>
                                                {log.old_values
                                                    ? JSON.stringify(log.old_values)
                                                    : '—'}
                                            </div>
                                            <div className="break-words">
                                                <span className="font-semibold text-slate-500">
                                                    After:{' '}
                                                </span>
                                                {log.new_values
                                                    ? JSON.stringify(log.new_values)
                                                    : '—'}
                                            </div>
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}

                    {logs.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-4 py-3">
                            <p className="text-xs text-slate-500">
                                Page {logs.current_page} of {logs.last_page}
                            </p>
                            <div className="flex flex-wrap gap-1">
                                {logs.links.map((link, index) => (
                                    <Link
                                        key={`${link.label}-${index}`}
                                        href={link.url ?? '#'}
                                        preserveScroll
                                        className={`rounded-md px-2.5 py-1 text-xs font-medium transition ${
                                            link.active
                                                ? 'bg-indigo-600 text-white'
                                                : link.url
                                                  ? 'text-slate-600 hover:bg-slate-100'
                                                  : 'pointer-events-none text-slate-300'
                                        }`}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                    />
                                ))}
                            </div>
                        </div>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
