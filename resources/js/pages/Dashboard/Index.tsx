import { Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRight,
    Briefcase,
    Building2,
    CalendarDays,
    Clock3,
    Coffee,
    FileText,
    LogIn,
    LogOut,
    Pause,
    Play,
    Square,
    Timer,
    UserCheck,
} from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime, formatDuration } from '@/lib/datetime';
import type { SharedProps, WorkMode } from '@/types';

interface MetricCard {
    label: string;
    value: number;
    hint: string;
}

interface TeamActionCard {
    label: string;
    value: number;
    hint: string;
    href: string;
    tone: 'neutral' | 'info' | 'warning';
}

interface DashboardProfile {
    id: number;
    employee_code: string;
    job_title: string | null;
    default_work_mode: WorkMode;
    department_name: string | null;
    manager_name: string | null;
    joined_on: string | null;
}

interface DashboardMyDay {
    canTrackAttendance: boolean;
    canTrackTime: boolean;
    canManageDailyReport: boolean;
    defaultWorkMode: WorkMode;
    attendance: {
        id: number;
        status: 'clocked_in' | 'on_break' | 'clocked_out';
        work_mode: WorkMode;
        work_date: string;
        clocked_in_at: string;
        clocked_out_at: string | null;
        total_break_seconds: number;
        elapsed_work_seconds: number;
        active_break: {
            id: number;
            break_type: string;
            started_at: string;
        } | null;
    } | null;
    activeTimer: {
        id: number;
        status: 'running' | 'paused';
        started_at: string;
        duration_seconds: number;
        task: { id: number; title: string };
        project: { code: string; name: string };
    } | null;
    trackableTasks: Array<{ id: number; label: string }>;
    todayReport: {
        id: number;
        status: string;
        source_mode: string;
        generation_version: number;
        daily_tracked_seconds: number;
        has_incomplete_timer: boolean;
        has_pending_correction: boolean;
        submitted_at: string | null;
        is_editable: boolean;
    } | null;
}

interface DashboardProps {
    metrics: MetricCard[];
    profile: DashboardProfile | null;
    myDay: DashboardMyDay | null;
    teamActions: TeamActionCard[];
    todayWorkDate: string;
    serverUtcNow: string;
}

export default function Dashboard({
    metrics,
    profile,
    myDay,
    teamActions,
    todayWorkDate,
    serverUtcNow,
}: DashboardProps) {
    const { props } = usePage<SharedProps>();
    const user = props.auth.user;
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const [workMode, setWorkMode] = useState<WorkMode>(myDay?.defaultWorkMode ?? 'office');
    const [selectedTaskId, setSelectedTaskId] = useState<string>(
        myDay?.trackableTasks[0] ? String(myDay.trackableTasks[0].id) : '',
    );
    const [busyAction, setBusyAction] = useState<string | null>(null);

    const runAction = (
        key: string,
        url: string,
        data: Record<string, string | number | boolean | null | undefined> = {},
    ) => {
        setBusyAction(key);
        router.post(url, data, {
            preserveScroll: true,
            onFinish: () => setBusyAction(null),
        });
    };

    const attendance = myDay?.attendance ?? null;
    const isClockedIn = attendance !== null && attendance.status !== 'clocked_out';
    const isOnBreak = attendance !== null && attendance.status === 'on_break';
    const activeTimer = myDay?.activeTimer ?? null;
    const todayReport = myDay?.todayReport ?? null;

    return (
        <AppLayout title="Dashboard">
            <div className="space-y-6">
                {/* Welcome Header */}
                <Card className="p-6">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="text-xl font-semibold text-slate-900">
                                Welcome back, {user?.name}
                            </h2>
                            <p className="mt-1 text-sm text-slate-500">
                                Authoritative server time:{' '}
                                <span className="font-medium text-slate-700">
                                    {formatDateTime(serverUtcNow, displayTimezone)} IST
                                </span>
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {(user?.roleLabels ?? user?.roles ?? []).map((role) => (
                                <Badge key={role} tone="info">
                                    <span>{role}</span>
                                </Badge>
                            ))}
                            <Badge tone="success">Active</Badge>
                        </div>
                    </div>
                </Card>

                {/* My Day: Inline Attendance + Active Timer + Today's Daily Report */}
                {myDay && (
                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        {/* Attendance Quick Action Card */}
                        {myDay.canTrackAttendance && (
                            <Card className="flex flex-col justify-between p-6">
                                <div>
                                    <div className="flex items-center justify-between gap-2">
                                        <div className="flex items-center gap-2">
                                            <Clock3 className="h-5 w-5 text-indigo-600" />
                                            <h3 className="text-base font-semibold text-slate-900">
                                                Today&apos;s Attendance
                                            </h3>
                                        </div>
                                        <Badge
                                            tone={
                                                isOnBreak
                                                    ? 'warning'
                                                    : isClockedIn
                                                      ? 'success'
                                                      : 'neutral'
                                            }
                                        >
                                            {isOnBreak
                                                ? 'On Break'
                                                : isClockedIn
                                                  ? 'Clocked In'
                                                  : attendance?.status === 'clocked_out'
                                                    ? 'Clocked Out'
                                                    : 'Not Clocked In'}
                                        </Badge>
                                    </div>

                                    {isClockedIn && attendance ? (
                                        <div className="mt-4 grid grid-cols-2 gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3.5 text-xs">
                                            <div>
                                                <p className="text-slate-500">Clocked In (IST)</p>
                                                <p className="mt-0.5 font-medium text-slate-900">
                                                    {formatDateTime(
                                                        attendance.clocked_in_at,
                                                        displayTimezone,
                                                    )}{' '}
                                                    &middot; {attendance.work_mode.toUpperCase()}
                                                </p>
                                            </div>
                                            <div>
                                                <p className="text-slate-500">Elapsed Net Work</p>
                                                <p className="mt-0.5 font-mono font-semibold text-slate-900">
                                                    {formatDuration(
                                                        attendance.elapsed_work_seconds,
                                                    )}
                                                </p>
                                            </div>
                                            {isOnBreak && attendance.active_break && (
                                                <div className="col-span-2 text-amber-700">
                                                    Active{' '}
                                                    <span className="font-medium capitalize">
                                                        {attendance.active_break.break_type}
                                                    </span>{' '}
                                                    break started at{' '}
                                                    {formatDateTime(
                                                        attendance.active_break.started_at,
                                                        displayTimezone,
                                                    )}
                                                    . End break before clocking out.
                                                </div>
                                            )}
                                        </div>
                                    ) : attendance?.status === 'clocked_out' ? (
                                        <div className="mt-4 rounded-lg border border-slate-200 bg-slate-50 p-3.5 text-xs text-slate-600">
                                            Last session today:{' '}
                                            <span className="font-medium text-slate-900">
                                                {formatDuration(attendance.elapsed_work_seconds)}
                                            </span>{' '}
                                            net work ({formatDuration(attendance.total_break_seconds)}{' '}
                                            breaks).
                                        </div>
                                    ) : (
                                        <p className="mt-3 text-sm text-slate-500">
                                            Select your work mode and clock in to begin today&apos;s
                                            attendance session.
                                        </p>
                                    )}
                                </div>

                                <div className="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                                    {!isClockedIn ? (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <select
                                                value={workMode}
                                                onChange={(e) =>
                                                    setWorkMode(e.target.value as WorkMode)
                                                }
                                                aria-label="Work mode"
                                                className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-800 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                                            >
                                                <option value="office">Office</option>
                                                <option value="remote">Remote</option>
                                            </select>
                                            <Button
                                                size="sm"
                                                disabled={busyAction !== null}
                                                onClick={() =>
                                                    runAction('clock-in', '/attendance/clock-in', {
                                                        work_mode: workMode,
                                                    })
                                                }
                                            >
                                                <LogIn className="h-4 w-4" />
                                                {busyAction === 'clock-in'
                                                    ? 'Clocking in...'
                                                    : 'Clock In'}
                                            </Button>
                                        </div>
                                    ) : isOnBreak ? (
                                        <Button
                                            size="sm"
                                            disabled={busyAction !== null}
                                            onClick={() =>
                                                runAction('end-break', '/attendance/breaks/end')
                                            }
                                        >
                                            <Coffee className="h-4 w-4" />
                                            {busyAction === 'end-break'
                                                ? 'Ending...'
                                                : 'End Break'}
                                        </Button>
                                    ) : (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Button
                                                size="sm"
                                                variant="secondary"
                                                disabled={busyAction !== null}
                                                onClick={() =>
                                                    runAction(
                                                        'start-break',
                                                        '/attendance/breaks/start',
                                                        { break_type: 'general' },
                                                    )
                                                }
                                            >
                                                <Coffee className="h-4 w-4" />
                                                Start Break
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="danger"
                                                disabled={busyAction !== null}
                                                onClick={() =>
                                                    runAction('clock-out', '/attendance/clock-out')
                                                }
                                            >
                                                <LogOut className="h-4 w-4" />
                                                Clock Out
                                            </Button>
                                        </div>
                                    )}

                                    <Link
                                        href="/attendance"
                                        className="inline-flex items-center gap-1 text-xs font-medium text-indigo-600 hover:text-indigo-500"
                                    >
                                        Attendance
                                        <ArrowRight className="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </Card>
                        )}

                        {/* My Daily Work & Active Timer Card */}
                        {(myDay.canTrackTime || myDay.canManageDailyReport) && (
                            <Card className="flex flex-col justify-between p-6">
                                <div className="space-y-4">
                                    <div className="flex items-center justify-between gap-2">
                                        <div className="flex items-center gap-2">
                                            <Timer className="h-5 w-5 text-indigo-600" />
                                            <h3 className="text-base font-semibold text-slate-900">
                                                My Daily Work
                                            </h3>
                                        </div>
                                        {activeTimer && (
                                            <Badge
                                                tone={
                                                    activeTimer.status === 'running'
                                                        ? 'success'
                                                        : 'warning'
                                                }
                                            >
                                                {activeTimer.status === 'running'
                                                    ? 'Timer Running'
                                                    : 'Timer Paused'}
                                            </Badge>
                                        )}
                                    </div>

                                    {/* Task Timer Strip */}
                                    {myDay.canTrackTime && (
                                        <div className="rounded-lg border border-slate-200 bg-slate-50 p-3.5">
                                            {activeTimer ? (
                                                <div className="space-y-2.5">
                                                    <div className="flex items-start justify-between gap-2">
                                                        <div className="min-w-0">
                                                            <p className="truncate text-sm font-medium text-slate-900">
                                                                [{activeTimer.project.code}]{' '}
                                                                {activeTimer.task.title}
                                                            </p>
                                                            <p className="text-xs text-slate-500">
                                                                Started{' '}
                                                                {formatDateTime(
                                                                    activeTimer.started_at,
                                                                    displayTimezone,
                                                                )}{' '}
                                                                IST
                                                            </p>
                                                        </div>
                                                        <span className="font-mono text-sm font-semibold text-indigo-700">
                                                            {formatDuration(
                                                                activeTimer.duration_seconds,
                                                            )}
                                                        </span>
                                                    </div>
                                                    <div className="flex flex-wrap gap-2">
                                                        {activeTimer.status === 'running' ? (
                                                            <Button
                                                                size="sm"
                                                                variant="secondary"
                                                                disabled={busyAction !== null}
                                                                onClick={() =>
                                                                    runAction(
                                                                        'pause-timer',
                                                                        '/time-tracking/pause',
                                                                    )
                                                                }
                                                            >
                                                                <Pause className="h-3.5 w-3.5" />
                                                                Pause
                                                            </Button>
                                                        ) : (
                                                            <Button
                                                                size="sm"
                                                                disabled={busyAction !== null}
                                                                onClick={() =>
                                                                    runAction(
                                                                        'resume-timer',
                                                                        '/time-tracking/resume',
                                                                    )
                                                                }
                                                            >
                                                                <Play className="h-3.5 w-3.5" />
                                                                Resume
                                                            </Button>
                                                        )}
                                                        <Button
                                                            size="sm"
                                                            variant="danger"
                                                            disabled={busyAction !== null}
                                                            onClick={() =>
                                                                runAction(
                                                                    'stop-timer',
                                                                    '/time-tracking/stop',
                                                                )
                                                            }
                                                        >
                                                            <Square className="h-3.5 w-3.5" />
                                                            Stop
                                                        </Button>
                                                    </div>
                                                </div>
                                            ) : myDay.trackableTasks.length > 0 ? (
                                                <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                                                    <select
                                                        value={selectedTaskId}
                                                        onChange={(e) =>
                                                            setSelectedTaskId(e.target.value)
                                                        }
                                                        aria-label="Select task to track"
                                                        className="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-800 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                                                    >
                                                        {myDay.trackableTasks.map((task) => (
                                                            <option key={task.id} value={task.id}>
                                                                {task.label}
                                                            </option>
                                                        ))}
                                                    </select>
                                                    <Button
                                                        size="sm"
                                                        disabled={
                                                            busyAction !== null || !selectedTaskId
                                                        }
                                                        onClick={() =>
                                                            runAction(
                                                                'start-timer',
                                                                '/time-tracking/start',
                                                                {
                                                                    task_id: Number(selectedTaskId),
                                                                },
                                                            )
                                                        }
                                                    >
                                                        <Play className="h-3.5 w-3.5" />
                                                        Start Timer
                                                    </Button>
                                                </div>
                                            ) : (
                                                <p className="text-xs text-slate-500">
                                                    No assigned trackable tasks available right now.
                                                </p>
                                            )}
                                        </div>
                                    )}

                                    {/* Today's Automated Daily Report Status */}
                                    {myDay.canManageDailyReport && (
                                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-xs">
                                            <div className="flex items-center gap-2">
                                                <FileText className="h-4 w-4 text-slate-400" />
                                                <div>
                                                    <p className="font-medium text-slate-800">
                                                        Daily Report (
                                                        {formatDateOnly(todayWorkDate)})
                                                    </p>
                                                    <p className="text-slate-500">
                                                        {todayReport ? (
                                                            <>
                                                                <span className="capitalize">
                                                                    {todayReport.status.replaceAll(
                                                                        '_',
                                                                        ' ',
                                                                    )}
                                                                </span>{' '}
                                                                &middot;{' '}
                                                                {formatDuration(
                                                                    todayReport.daily_tracked_seconds,
                                                                )}{' '}
                                                                tracked
                                                            </>
                                                        ) : (
                                                            'Not generated yet'
                                                        )}
                                                    </p>
                                                </div>
                                                {todayReport?.has_incomplete_timer && (
                                                    <span title="Incomplete timer warning">
                                                        <AlertTriangle className="h-4 w-4 text-amber-500" />
                                                    </span>
                                                )}
                                            </div>

                                            {todayReport ? (
                                                <Link href={`/daily-reports/${todayReport.id}`}>
                                                    <Button size="sm" variant="secondary">
                                                        {todayReport.is_editable
                                                            ? 'Review & Submit'
                                                            : 'View Report'}
                                                    </Button>
                                                </Link>
                                            ) : (
                                                <Button
                                                    size="sm"
                                                    variant="secondary"
                                                    disabled={busyAction !== null}
                                                    onClick={() =>
                                                        runAction(
                                                            'generate-report',
                                                            '/daily-reports/generate',
                                                            { work_date: todayWorkDate },
                                                        )
                                                    }
                                                >
                                                    Open Today&apos;s Report
                                                </Button>
                                            )}
                                        </div>
                                    )}
                                </div>

                                <div className="mt-5 flex flex-wrap items-center gap-4 border-t border-slate-100 pt-4 text-xs font-medium text-indigo-600">
                                    <Link
                                        href="/tasks"
                                        className="inline-flex items-center gap-1 hover:text-indigo-500"
                                    >
                                        My Tasks
                                        <ArrowRight className="h-3.5 w-3.5" />
                                    </Link>
                                    {myDay.canTrackTime && (
                                        <Link
                                            href="/time-tracking"
                                            className="inline-flex items-center gap-1 hover:text-indigo-500"
                                        >
                                            Time Tracker
                                            <ArrowRight className="h-3.5 w-3.5" />
                                        </Link>
                                    )}
                                    {myDay.canManageDailyReport && (
                                        <Link
                                            href="/daily-reports"
                                            className="inline-flex items-center gap-1 hover:text-indigo-500"
                                        >
                                            All Reports
                                            <ArrowRight className="h-3.5 w-3.5" />
                                        </Link>
                                    )}
                                </div>
                            </Card>
                        )}
                    </div>
                )}

                {/* Manager / Admin Pending Team Actions */}
                {teamActions.length > 0 && (
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {teamActions.map((item) => (
                            <Link key={item.label} href={item.href} className="group block">
                                <Card className="p-5 transition hover:border-indigo-300 hover:shadow-sm">
                                    <div className="flex items-center justify-between gap-2">
                                        <p className="text-xs font-medium tracking-wide text-slate-500 uppercase">
                                            {item.label}
                                        </p>
                                        <Badge tone={item.tone}>
                                            <ArrowRight className="h-3 w-3 transition group-hover:translate-x-0.5" />
                                        </Badge>
                                    </div>
                                    <p className="mt-2 text-3xl font-semibold tabular-nums text-slate-900">
                                        {item.value}
                                    </p>
                                    <p className="mt-1 text-xs text-slate-400">{item.hint}</p>
                                </Card>
                            </Link>
                        ))}
                    </div>
                )}

                {/* Existing Org Metrics */}
                {metrics.length > 0 && (
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {metrics.map((metric) => (
                            <Card key={metric.label} className="p-5">
                                <p className="text-xs font-medium tracking-wide text-slate-500 uppercase">
                                    {metric.label}
                                </p>
                                <p className="mt-2 text-3xl font-semibold tabular-nums text-slate-900">
                                    {metric.value}
                                </p>
                                <p className="mt-1 text-xs text-slate-400">{metric.hint}</p>
                            </Card>
                        ))}
                    </div>
                )}

                {/* Employee Profile */}
                <Card className="p-6">
                    <div className="mb-4 flex items-center justify-between">
                        <h3 className="text-base font-semibold text-slate-900">Employee Profile</h3>
                        {profile && (
                            <Link
                                href={`/employees/${profile.id}`}
                                className="text-xs font-medium text-indigo-600 hover:text-indigo-500"
                            >
                                View details
                            </Link>
                        )}
                    </div>

                    {profile ? (
                        <dl className="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 lg:grid-cols-5">
                            <div className="flex items-start gap-2.5">
                                <UserCheck className="mt-0.5 h-4 w-4 text-slate-400" />
                                <div>
                                    <dt className="text-xs text-slate-500">Employee Code</dt>
                                    <dd className="font-medium text-slate-900">
                                        {profile.employee_code}
                                    </dd>
                                </div>
                            </div>
                            <div className="flex items-start gap-2.5">
                                <Briefcase className="mt-0.5 h-4 w-4 text-slate-400" />
                                <div>
                                    <dt className="text-xs text-slate-500">Role / Title</dt>
                                    <dd className="font-medium text-slate-900">
                                        {profile.job_title ?? '—'}
                                    </dd>
                                </div>
                            </div>
                            <div className="flex items-start gap-2.5">
                                <Building2 className="mt-0.5 h-4 w-4 text-slate-400" />
                                <div>
                                    <dt className="text-xs text-slate-500">Department</dt>
                                    <dd className="font-medium text-slate-900">
                                        {profile.department_name ?? '—'}
                                    </dd>
                                </div>
                            </div>
                            <div className="flex items-start gap-2.5">
                                <CalendarDays className="mt-0.5 h-4 w-4 text-slate-400" />
                                <div>
                                    <dt className="text-xs text-slate-500">Joined On</dt>
                                    <dd className="font-medium text-slate-900">
                                        {formatDateOnly(profile.joined_on)}
                                    </dd>
                                </div>
                            </div>
                            <div>
                                <dt className="text-xs text-slate-500">Default Work Mode</dt>
                                <dd className="mt-1">
                                    <Badge
                                        tone={
                                            profile.default_work_mode === 'remote'
                                                ? 'info'
                                                : 'neutral'
                                        }
                                    >
                                        <span className="capitalize">
                                            {profile.default_work_mode}
                                        </span>
                                    </Badge>
                                </dd>
                            </div>
                        </dl>
                    ) : (
                        <p className="text-sm text-slate-500">
                            No employee profile is linked to this account yet.
                        </p>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
