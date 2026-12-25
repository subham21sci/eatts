import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Coffee, LogIn, LogOut, Play } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime, formatDuration } from '@/lib/datetime';
import type {
    AttendanceHistoryItem,
    AttendanceStatus,
    BreakItem,
    BreakType,
    Paginated,
    SelectOption,
    SharedProps,
    WorkMode,
} from '@/types';

interface ActiveSessionData {
    id: number;
    work_date: string;
    work_mode: WorkMode;
    status: AttendanceStatus;
    clocked_in_at: string;
    total_break_seconds: number;
    active_break: {
        id: number;
        break_type: BreakType;
        started_at: string;
    } | null;
    breaks: BreakItem[];
}

interface AttendanceIndexProps {
    serverUtcNow: string;
    todayWorkDate: string;
    defaultWorkMode: WorkMode;
    activeSession: ActiveSessionData | null;
    history: Paginated<AttendanceHistoryItem>;
    filters: {
        from: string;
        to: string;
    };
    workModes: SelectOption<WorkMode>[];
    breakTypes: SelectOption<BreakType>[];
}

function statusBadgeTone(status: AttendanceStatus) {
    if (status === 'clocked_in') {
        return 'success';
    }

    if (status === 'on_break') {
        return 'warning';
    }

    return 'neutral';
}

function statusLabel(status: AttendanceStatus) {
    if (status === 'clocked_in') {
        return 'Clocked In';
    }

    if (status === 'on_break') {
        return 'On Break';
    }

    return 'Clocked Out';
}

export default function AttendanceIndex({
    serverUtcNow,
    todayWorkDate,
    defaultWorkMode,
    activeSession,
    history,
    filters,
    workModes,
    breakTypes,
}: AttendanceIndexProps) {
    const { props } = usePage<SharedProps>();
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const clockInForm = useForm({
        work_mode: defaultWorkMode,
    });

    const breakForm = useForm({
        break_type: 'general' as BreakType,
    });

    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [nowMs, setNowMs] = useState(() => new Date(serverUtcNow).getTime());

    // Visual preview only; authoritative timestamps and durations are always computed on the backend.
    useEffect(() => {
        if (!activeSession) {
            return;
        }

        const serverOffset = new Date(serverUtcNow).getTime() - Date.now();
        const interval = window.setInterval(() => {
            setNowMs(Date.now() + serverOffset);
        }, 1000);

        return () => window.clearInterval(interval);
    }, [activeSession, serverUtcNow]);

    const activeBreakElapsed = activeSession?.active_break
        ? Math.max(
              0,
              Math.floor(
                  (nowMs - new Date(activeSession.active_break.started_at).getTime()) / 1000,
              ),
          )
        : 0;

    const totalBreakPreview = activeSession
        ? activeSession.total_break_seconds + activeBreakElapsed
        : 0;

    const grossElapsedPreview = activeSession
        ? Math.max(0, Math.floor((nowMs - new Date(activeSession.clocked_in_at).getTime()) / 1000))
        : 0;

    const netWorkPreview = Math.max(0, grossElapsedPreview - totalBreakPreview);

    const handleClockIn = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        clockInForm.post('/attendance/clock-in');
    };

    const handleClockOut = () => {
        router.post('/attendance/clock-out');
    };

    const handleStartBreak = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        breakForm.post('/attendance/breaks/start');
    };

    const handleEndBreak = () => {
        router.post('/attendance/breaks/end');
    };

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/attendance', { from, to }, { preserveState: true, replace: true });
    };

    const handleReset = () => {
        setFrom('');
        setTo('');
        router.get('/attendance', {}, { replace: true });
    };

    return (
        <AppLayout title="Attendance">
            <div className="space-y-6">
                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="p-6 lg:col-span-2">
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <p className="text-xs font-medium uppercase tracking-wide text-slate-500">
                                    Today &middot; {formatDateOnly(todayWorkDate)} (IST)
                                </p>
                                <div className="mt-2 flex items-center gap-2.5">
                                    <h2 className="text-xl font-semibold text-slate-900">
                                        {activeSession
                                            ? statusLabel(activeSession.status)
                                            : 'Not Clocked In'}
                                    </h2>
                                    <Badge
                                        tone={
                                            activeSession
                                                ? statusBadgeTone(activeSession.status)
                                                : 'neutral'
                                        }
                                    >
                                        {activeSession ? activeSession.work_mode.toUpperCase() : 'OFF'}
                                    </Badge>
                                </div>
                                {activeSession && (
                                    <p className="mt-1 text-xs text-slate-500">
                                        Clocked in at{' '}
                                        {formatDateTime(
                                            activeSession.clocked_in_at,
                                            displayTimezone,
                                        )}{' '}
                                        IST
                                    </p>
                                )}
                            </div>

                            {activeSession && (
                                <div className="grid grid-cols-2 gap-4 text-right sm:text-left">
                                    <div>
                                        <p className="text-xs text-slate-500">Working (est.)</p>
                                        <p className="font-mono text-2xl font-semibold tabular-nums text-slate-900">
                                            {formatDuration(netWorkPreview)}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-slate-500">Break total</p>
                                        <p className="font-mono text-2xl font-semibold tabular-nums text-amber-700">
                                            {formatDuration(totalBreakPreview)}
                                        </p>
                                    </div>
                                </div>
                            )}
                        </div>

                        <div className="mt-6 border-t border-slate-100 pt-5">
                            {!activeSession ? (
                                <form
                                    onSubmit={handleClockIn}
                                    className="flex flex-col gap-3 sm:flex-row sm:items-end"
                                >
                                    <div className="w-full sm:w-48">
                                        <Label htmlFor="work_mode">Work mode</Label>
                                        <select
                                            id="work_mode"
                                            value={clockInForm.data.work_mode}
                                            onChange={(event) =>
                                                clockInForm.setData(
                                                    'work_mode',
                                                    event.target.value as WorkMode,
                                                )
                                            }
                                            className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                                        >
                                            {workModes.map((mode) => (
                                                <option key={mode.value} value={mode.value}>
                                                    {mode.label}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <Button type="submit" disabled={clockInForm.processing}>
                                        <LogIn className="h-4 w-4" />
                                        {clockInForm.processing ? 'Clocking in...' : 'Clock In'}
                                    </Button>
                                </form>
                            ) : (
                                <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                                    {activeSession.active_break ? (
                                        <div className="flex flex-wrap items-center gap-3">
                                            <div className="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 ring-1 ring-inset ring-amber-200">
                                                Active{' '}
                                                <span className="font-semibold capitalize">
                                                    {activeSession.active_break.break_type}
                                                </span>{' '}
                                                break since{' '}
                                                {formatDateTime(
                                                    activeSession.active_break.started_at,
                                                    displayTimezone,
                                                )}{' '}
                                                ({formatDuration(activeBreakElapsed)})
                                            </div>
                                            <Button variant="secondary" onClick={handleEndBreak}>
                                                <Play className="h-4 w-4" />
                                                End Break
                                            </Button>
                                        </div>
                                    ) : (
                                        <form
                                            onSubmit={handleStartBreak}
                                            className="flex flex-wrap items-center gap-2"
                                        >
                                            <select
                                                value={breakForm.data.break_type}
                                                onChange={(event) =>
                                                    breakForm.setData(
                                                        'break_type',
                                                        event.target.value as BreakType,
                                                    )
                                                }
                                                className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                                            >
                                                {breakTypes.map((type) => (
                                                    <option key={type.value} value={type.value}>
                                                        {type.label}
                                                    </option>
                                                ))}
                                            </select>
                                            <Button
                                                type="submit"
                                                variant="secondary"
                                                disabled={breakForm.processing}
                                            >
                                                <Coffee className="h-4 w-4" />
                                                Start Break
                                            </Button>
                                        </form>
                                    )}

                                    <div className="flex flex-col items-start gap-1 sm:items-end">
                                        <Button
                                            variant="danger"
                                            onClick={handleClockOut}
                                            disabled={Boolean(activeSession.active_break)}
                                        >
                                            <LogOut className="h-4 w-4" />
                                            Clock Out
                                        </Button>
                                        {activeSession.active_break && (
                                            <span className="text-[11px] text-amber-700">
                                                End your active break before clocking out.
                                            </span>
                                        )}
                                    </div>
                                </div>
                            )}
                        </div>
                        <p className="mt-4 text-[11px] text-slate-400">
                            All authoritative timestamps are generated by the server in UTC and
                            displayed in {displayTimezone}. Live counters are display previews only.
                        </p>
                    </Card>

                    <Card className="p-6">
                        <h3 className="text-sm font-semibold text-slate-900">
                            Current Session Breaks
                        </h3>
                        {activeSession && activeSession.breaks.length > 0 ? (
                            <ul className="mt-3 divide-y divide-slate-100 text-xs">
                                {activeSession.breaks.map((brk) => (
                                    <li
                                        key={brk.id}
                                        className="flex items-center justify-between py-2.5"
                                    >
                                        <div>
                                            <p className="font-medium capitalize text-slate-800">
                                                {brk.break_type}
                                            </p>
                                            <p className="text-slate-500">
                                                {formatDateTime(brk.started_at, displayTimezone)}
                                            </p>
                                        </div>
                                        <span className="font-mono font-medium text-slate-700">
                                            {brk.ended_at
                                                ? formatDuration(brk.duration_seconds)
                                                : 'Active'}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="mt-3 text-xs text-slate-500">
                                {activeSession
                                    ? 'No breaks recorded for the current session.'
                                    : 'Clock in to track breaks for today.'}
                            </p>
                        )}
                    </Card>
                </div>

                <Card className="overflow-hidden">
                    <div className="flex flex-col gap-3 border-b border-slate-200 p-4 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h3 className="text-sm font-semibold text-slate-900">
                                Attendance History
                            </h3>
                            <p className="text-xs text-slate-500">
                                Click any session to view breaks, event history, or request a
                                correction.
                            </p>
                        </div>

                        <form
                            onSubmit={handleFilter}
                            className="flex flex-wrap items-end gap-2"
                        >
                            <div>
                                <Label htmlFor="from" className="text-xs">
                                    From
                                </Label>
                                <Input
                                    id="from"
                                    type="date"
                                    value={from}
                                    onChange={(event) => setFrom(event.target.value)}
                                    className="mt-1 w-38"
                                />
                            </div>
                            <div>
                                <Label htmlFor="to" className="text-xs">
                                    To
                                </Label>
                                <Input
                                    id="to"
                                    type="date"
                                    value={to}
                                    onChange={(event) => setTo(event.target.value)}
                                    className="mt-1 w-38"
                                />
                            </div>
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
                        </form>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead className="bg-slate-50 text-xs font-medium uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Work Date</th>
                                    <th className="px-4 py-3">Mode</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3">Clock In (IST)</th>
                                    <th className="px-4 py-3">Clock Out (IST)</th>
                                    <th className="px-4 py-3">Breaks</th>
                                    <th className="px-4 py-3">Net Work</th>
                                    <th className="px-4 py-3 text-right">Details</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {history.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={8}
                                            className="px-4 py-10 text-center text-sm text-slate-500"
                                        >
                                            No attendance records found.
                                        </td>
                                    </tr>
                                ) : (
                                    history.data.map((session) => (
                                        <tr key={session.id} className="hover:bg-slate-50/70">
                                            <td className="whitespace-nowrap px-4 py-3 font-medium text-slate-900">
                                                {formatDateOnly(session.work_date)}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge
                                                    tone={
                                                        session.work_mode === 'remote'
                                                            ? 'info'
                                                            : 'neutral'
                                                    }
                                                >
                                                    <span className="capitalize">
                                                        {session.work_mode}
                                                    </span>
                                                </Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge tone={statusBadgeTone(session.status)}>
                                                    {statusLabel(session.status)}
                                                </Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {formatDateTime(
                                                    session.clocked_in_at,
                                                    displayTimezone,
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {session.clocked_out_at
                                                    ? formatDateTime(
                                                          session.clocked_out_at,
                                                          displayTimezone,
                                                      )
                                                    : '—'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-600">
                                                {session.breaks_count} (
                                                {formatDuration(session.total_break_seconds)})
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 font-mono text-xs font-medium text-slate-900">
                                                {session.clocked_out_at
                                                    ? formatDuration(session.net_work_seconds)
                                                    : 'In progress'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-right">
                                                <Link
                                                    href={`/attendance/${session.id}`}
                                                    className="text-xs font-medium text-indigo-600 hover:text-indigo-500"
                                                >
                                                    View
                                                </Link>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {history.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-end gap-1 border-t border-slate-200 px-4 py-3">
                            {history.links.map((link, index) => (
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
