import { router, useForm, usePage } from '@inertiajs/react';
import { ArrowRightLeft, Pause, Play, Square } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime, formatDuration } from '@/lib/datetime';
import type {
    SharedProps,
    TaskTimeSessionItem,
    TaskTimerStatus,
    TrackableTaskOption,
} from '@/types';

interface ActiveTimerData {
    id: number;
    work_date: string;
    status: TaskTimerStatus;
    started_at: string;
    accumulated_seconds: number;
    current_segment_started_at: string | null;
    computed_duration_seconds: number;
    task: {
        id: number;
        title: string;
        status: string;
    };
    project: {
        id: number;
        code: string;
        name: string;
    };
}

interface TimeTrackingIndexProps {
    serverUtcNow: string;
    todayWorkDate: string;
    todayTotalSeconds: number;
    activeSession: ActiveTimerData | null;
    trackableTasks: TrackableTaskOption[];
    recentSessions: TaskTimeSessionItem[];
}

function timerTone(status: TaskTimerStatus) {
    if (status === 'running') return 'success';
    if (status === 'paused') return 'warning';
    return 'neutral';
}

export default function TimeTrackingIndex({
    serverUtcNow,
    todayWorkDate,
    todayTotalSeconds,
    activeSession,
    trackableTasks,
    recentSessions,
}: TimeTrackingIndexProps) {
    const { props } = usePage<SharedProps>();
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const startForm = useForm({
        task_id: trackableTasks[0]?.id ? String(trackableTasks[0].id) : '',
    });

    const switchForm = useForm({
        task_id: '',
    });

    const [nowMs, setNowMs] = useState(() => new Date(serverUtcNow).getTime());

    // Visual preview synchronized to backend UTC timestamps; authoritative duration is always computed server-side.
    useEffect(() => {
        if (!activeSession || activeSession.status !== 'running') {
            return;
        }

        const serverOffset = new Date(serverUtcNow).getTime() - Date.now();
        const interval = window.setInterval(() => {
            setNowMs(Date.now() + serverOffset);
        }, 1000);

        return () => window.clearInterval(interval);
    }, [activeSession, serverUtcNow]);

    const currentSegmentElapsed =
        activeSession?.status === 'running' && activeSession.current_segment_started_at
            ? Math.max(
                  0,
                  Math.floor(
                      (nowMs - new Date(activeSession.current_segment_started_at).getTime()) / 1000,
                  ),
              )
            : 0;

    const displayedActiveDuration = activeSession
        ? activeSession.status === 'running'
            ? activeSession.accumulated_seconds + currentSegmentElapsed
            : activeSession.accumulated_seconds
        : 0;

    const displayedTodayTotal =
        activeSession?.status === 'running' && activeSession.work_date === todayWorkDate
            ? Math.max(
                  0,
                  todayTotalSeconds -
                      activeSession.computed_duration_seconds +
                      displayedActiveDuration,
              )
            : todayTotalSeconds;

    const switchCandidates = activeSession
        ? trackableTasks.filter((task) => task.id !== activeSession.task.id)
        : [];

    const handleStart = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!startForm.data.task_id) return;
        startForm.post('/time-tracking/start');
    };

    const handlePause = () => router.post('/time-tracking/pause');
    const handleResume = () => router.post('/time-tracking/resume');
    const handleStop = () => router.post('/time-tracking/stop');

    const handleSwitch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!switchForm.data.task_id) return;
        switchForm.post('/time-tracking/switch', {
            onSuccess: () => switchForm.reset('task_id'),
        });
    };

    return (
        <AppLayout title="Time Tracker">
            <div className="space-y-6">
                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="p-6 lg:col-span-2">
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge
                                        tone={
                                            activeSession ? timerTone(activeSession.status) : 'neutral'
                                        }
                                    >
                                        <span className="uppercase">
                                            {activeSession ? activeSession.status : 'IDLE'}
                                        </span>
                                    </Badge>
                                    {activeSession && (
                                        <span className="font-mono text-xs text-slate-500">
                                            {activeSession.project.code}
                                        </span>
                                    )}
                                </div>
                                <h2 className="mt-2 text-xl font-semibold text-slate-900">
                                    {activeSession
                                        ? activeSession.task.title
                                        : 'No Active Task Timer'}
                                </h2>
                                <p className="mt-1 text-xs text-slate-500">
                                    {activeSession
                                        ? `${activeSession.project.name} · Started ${formatDateTime(
                                              activeSession.started_at,
                                              displayTimezone,
                                          )} IST`
                                        : 'Select an assigned task below to begin tracking time.'}
                                </p>
                            </div>

                            <div className="text-right">
                                <p className="text-xs text-slate-500">Elapsed (server-synced)</p>
                                <p
                                    className={`font-mono text-3xl font-semibold tabular-nums ${
                                        activeSession?.status === 'running'
                                            ? 'text-emerald-700'
                                            : activeSession?.status === 'paused'
                                              ? 'text-amber-700'
                                              : 'text-slate-400'
                                    }`}
                                >
                                    {formatDuration(displayedActiveDuration)}
                                </p>
                            </div>
                        </div>

                        <div className="mt-6 border-t border-slate-100 pt-5">
                            {!activeSession ? (
                                <form
                                    onSubmit={handleStart}
                                    className="flex flex-col gap-3 sm:flex-row sm:items-end"
                                >
                                    <div className="flex-1">
                                        <Label htmlFor="start_task_id">Assigned task</Label>
                                        <select
                                            id="start_task_id"
                                            value={startForm.data.task_id}
                                            onChange={(e) =>
                                                startForm.setData('task_id', e.target.value)
                                            }
                                            className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
                                        >
                                            {trackableTasks.length === 0 ? (
                                                <option value="">
                                                    No trackable assigned tasks
                                                </option>
                                            ) : (
                                                trackableTasks.map((task) => (
                                                    <option key={task.id} value={task.id}>
                                                        [{task.project.code}] {task.title}
                                                    </option>
                                                ))
                                            )}
                                        </select>
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={
                                            startForm.processing || trackableTasks.length === 0
                                        }
                                    >
                                        <Play className="h-4 w-4" />
                                        Start Timer
                                    </Button>
                                </form>
                            ) : (
                                <div className="space-y-4">
                                    <div className="flex flex-wrap gap-2">
                                        {activeSession.status === 'running' ? (
                                            <Button variant="secondary" onClick={handlePause}>
                                                <Pause className="h-4 w-4" />
                                                Pause
                                            </Button>
                                        ) : (
                                            <Button onClick={handleResume}>
                                                <Play className="h-4 w-4" />
                                                Resume
                                            </Button>
                                        )}
                                        <Button variant="danger" onClick={handleStop}>
                                            <Square className="h-4 w-4" />
                                            Stop
                                        </Button>
                                    </div>

                                    {switchCandidates.length > 0 && (
                                        <form
                                            onSubmit={handleSwitch}
                                            className="flex flex-col gap-2 rounded-lg bg-slate-50 p-3 sm:flex-row sm:items-end"
                                        >
                                            <div className="flex-1">
                                                <Label htmlFor="switch_task_id" className="text-xs">
                                                    Switch atomically to another assigned task
                                                </Label>
                                                <select
                                                    id="switch_task_id"
                                                    value={switchForm.data.task_id}
                                                    onChange={(e) =>
                                                        switchForm.setData(
                                                            'task_id',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900"
                                                >
                                                    <option value="">Select target task...</option>
                                                    {switchCandidates.map((task) => (
                                                        <option key={task.id} value={task.id}>
                                                            [{task.project.code}] {task.title}
                                                        </option>
                                                    ))}
                                                </select>
                                            </div>
                                            <Button
                                                type="submit"
                                                size="sm"
                                                variant="secondary"
                                                disabled={
                                                    switchForm.processing ||
                                                    !switchForm.data.task_id
                                                }
                                            >
                                                <ArrowRightLeft className="h-3.5 w-3.5" />
                                                Switch Task
                                            </Button>
                                        </form>
                                    )}
                                </div>
                            )}
                        </div>
                        <p className="mt-4 text-[11px] text-slate-400">
                            Paused segments do not accumulate time. Timer state is restored from the
                            server across refreshes and logins.
                        </p>
                    </Card>

                    <Card className="flex flex-col justify-between p-6">
                        <div>
                            <p className="text-xs font-medium uppercase tracking-wide text-slate-500">
                                Daily Tracked Total (IST)
                            </p>
                            <p className="mt-1 text-xs text-slate-400">
                                {formatDateOnly(todayWorkDate)}
                            </p>
                            <p className="mt-4 font-mono text-3xl font-semibold tabular-nums text-slate-900">
                                {formatDuration(displayedTodayTotal)}
                            </p>
                        </div>
                        <p className="mt-6 text-xs text-slate-500">
                            Only assigned <span className="font-medium">To Do</span> or{' '}
                            <span className="font-medium">In Progress</span> tasks in non-archived
                            projects can be tracked.
                        </p>
                    </Card>
                </div>

                <Card className="overflow-hidden">
                    <div className="border-b border-slate-200 px-5 py-3.5">
                        <h3 className="text-sm font-semibold text-slate-900">
                            Recent Time Sessions
                        </h3>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead className="bg-slate-50 text-xs font-medium uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Date</th>
                                    <th className="px-4 py-3">Task</th>
                                    <th className="px-4 py-3">Project</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3">Start (IST)</th>
                                    <th className="px-4 py-3">End (IST)</th>
                                    <th className="px-4 py-3 text-right">Duration</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {recentSessions.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-10 text-center text-sm text-slate-500"
                                        >
                                            No task time sessions recorded yet.
                                        </td>
                                    </tr>
                                ) : (
                                    recentSessions.map((session) => (
                                        <tr key={session.id} className="hover:bg-slate-50/70">
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-700">
                                                {formatDateOnly(session.work_date)}
                                            </td>
                                            <td className="px-4 py-3 font-medium text-slate-900">
                                                {session.task.title}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                <span className="font-mono">
                                                    {session.project.code}
                                                </span>{' '}
                                                &middot; {session.project.name}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge tone={timerTone(session.status)}>
                                                    <span className="capitalize">
                                                        {session.status}
                                                    </span>
                                                </Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {formatDateTime(
                                                    session.started_at,
                                                    displayTimezone,
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {session.ended_at
                                                    ? formatDateTime(
                                                          session.ended_at,
                                                          displayTimezone,
                                                      )
                                                    : 'Active'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-right font-mono text-xs font-medium text-slate-900">
                                                {formatDuration(session.duration_seconds)}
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
