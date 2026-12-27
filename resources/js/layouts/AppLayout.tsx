import { Head, Link, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    BarChart3,
    CalendarClock,
    CheckCircle2,
    CheckSquare,
    ClipboardCheck,
    Clock3,
    FileText,
    FolderKanban,
    LayoutDashboard,
    LogOut,
    Menu,
    ShieldCheck,
    Timer,
    UserCheck,
    Users,
    X,
} from 'lucide-react';
import { type ReactNode, useEffect, useState } from 'react';
import { formatTimeClock } from '@/lib/datetime';
import type { SharedProps } from '@/types';

interface AppLayoutProps {
    title: string;
    children: ReactNode;
}

export function AppLayout({ title, children }: AppLayoutProps) {
    const { props, url } = usePage<SharedProps>();
    const user = props.auth.user;
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [clock, setClock] = useState(() => formatTimeClock(new Date(), displayTimezone));

    useEffect(() => {
        const timer = window.setInterval(() => {
            setClock(formatTimeClock(new Date(), displayTimezone));
        }, 1000);

        return () => window.clearInterval(timer);
    }, [displayTimezone]);

    const permissions = user?.permissions ?? [];
    const canViewEmployees =
        permissions.includes('employees.view_any') ||
        permissions.includes('employees.view_team');
    const canViewOwnAttendance =
        permissions.includes('attendance.view_own') && user?.employee !== null;
    const canViewTeamAttendance =
        permissions.includes('attendance.view_any') ||
        permissions.includes('attendance.view_team');
    const canReviewCorrections =
        permissions.includes('attendance.corrections_review_any') ||
        permissions.includes('attendance.corrections_review_team');
    const canViewProjects =
        permissions.includes('projects.view_any') ||
        permissions.includes('projects.view_assigned');
    const canViewTasks =
        permissions.includes('tasks.view_any') ||
        permissions.includes('tasks.view_assigned');
    const canViewTimeTracker =
        permissions.includes('time_tracking.view_own') && user?.employee !== null;
    const canViewTimeHistory =
        permissions.includes('time_tracking.view_any') ||
        permissions.includes('time_tracking.view_team');
    const canManageDailyReports =
        permissions.includes('daily_reports.manage_own') && user?.employee !== null;
    const canReviewDailyReports =
        permissions.includes('daily_reports.review_any') ||
        permissions.includes('daily_reports.review_team');
    const canViewReports =
        permissions.includes('reports.view_any') || permissions.includes('reports.view_team');
    const canViewAuditLogs = permissions.includes('audit_logs.view');
    const canViewRoles = permissions.includes('roles.view');
    const canViewPermissions = permissions.includes('permissions.view');
    const canViewUserAccess = permissions.includes('user_access.view');
    const canViewAccessHistory = permissions.includes('access_history.view');

    const accessControlNavigation = [
        {
            name: 'Roles',
            href: '/access-control/roles',
            icon: ShieldCheck,
            visible: canViewRoles,
        },
        {
            name: 'Permissions',
            href: '/access-control/permissions',
            icon: ShieldCheck,
            visible: canViewPermissions,
        },
        {
            name: 'User Access',
            href: '/access-control/users',
            icon: ShieldCheck,
            visible: canViewUserAccess,
        },
        {
            name: 'Access History',
            href: '/access-control/history',
            icon: ShieldCheck,
            visible: canViewAccessHistory,
        },
    ].filter((item) => item.visible);

    const navigation = [
        { name: 'Dashboard', href: '/dashboard', icon: LayoutDashboard, visible: true },
        { name: 'Attendance', href: '/attendance', icon: Clock3, visible: canViewOwnAttendance },
        {
            name: 'Team Attendance',
            href: '/attendance/team',
            icon: CalendarClock,
            visible: canViewTeamAttendance,
        },
        {
            name: 'Corrections',
            href: '/attendance/corrections',
            icon: ClipboardCheck,
            visible: canReviewCorrections,
        },
        { name: 'Projects', href: '/projects', icon: FolderKanban, visible: canViewProjects },
        { name: 'Tasks', href: '/tasks', icon: CheckSquare, visible: canViewTasks },
        { name: 'Time Tracker', href: '/time-tracking', icon: Timer, visible: canViewTimeTracker },
        {
            name: 'Time History',
            href: '/time-tracking/history',
            icon: CalendarClock,
            visible: canViewTimeHistory,
        },
        {
            name: 'Daily Reports',
            href: '/daily-reports',
            icon: FileText,
            visible: canManageDailyReports,
        },
        {
            name: 'Report Reviews',
            href: '/daily-reports/reviews',
            icon: ClipboardCheck,
            visible: canReviewDailyReports,
        },
        {
            name: 'Reports',
            href: '/reports/attendance',
            icon: BarChart3,
            visible: canViewReports,
        },
        { name: 'Employees', href: '/employees', icon: Users, visible: canViewEmployees },
        {
            name: 'My Profile',
            href: user?.employee ? `/employees/${user.employee.id}` : '/dashboard',
            icon: UserCheck,
            visible: !canViewEmployees && user?.employee !== null,
        },
        { name: 'Audit Logs', href: '/audit-logs', icon: ShieldCheck, visible: canViewAuditLogs },
    ].filter((item) => item.visible);

    const isActive = (href: string) => {
        if (href === '/attendance') {
            return (
                url === '/attendance' ||
                url.startsWith('/attendance?') ||
                (/^\/attendance\/\d+/.test(url) && !url.startsWith('/attendance/team'))
            );
        }

        if (href === '/reports/attendance') {
            return url.startsWith('/reports/');
        }

        if (href === '/daily-reports') {
            return (
                url === '/daily-reports' ||
                url.startsWith('/daily-reports?') ||
                url === '/daily-reports/create' ||
                /^\/daily-reports\/\d+/.test(url)
            );
        }

        return url === href || (href !== '/dashboard' && url.startsWith(`${href}/`));
    };

    const roleLabels =
        user?.roleLabels && user.roleLabels.length > 0
            ? user.roleLabels
            : (user?.roles ?? []);

    return (
        <>
            <Head title={title} />
            <div className="min-h-screen bg-slate-50">
                {sidebarOpen && (
                    <div
                        className="fixed inset-0 z-40 bg-slate-900/40 lg:hidden"
                        onClick={() => setSidebarOpen(false)}
                    />
                )}

                <aside
                    className={`fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-slate-200 bg-white transition-transform duration-200 lg:translate-x-0 ${
                        sidebarOpen ? 'translate-x-0' : '-translate-x-full'
                    }`}
                >
                    <div className="flex h-16 items-center justify-between border-b border-slate-200 px-5">
                        <Link href="/dashboard" className="flex items-center gap-2.5">
                            <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600 text-white">
                                <Clock3 className="h-4 w-4" />
                            </div>
                            <span className="text-sm font-semibold tracking-tight text-slate-900">
                                EATTS
                            </span>
                        </Link>
                        <button
                            type="button"
                            className="rounded-md p-1 text-slate-500 hover:bg-slate-100 lg:hidden"
                            onClick={() => setSidebarOpen(false)}
                            aria-label="Close navigation"
                        >
                            <X className="h-5 w-5" />
                        </button>
                    </div>

                    <nav className="flex-1 space-y-1 overflow-y-auto px-3 py-4">
                        {navigation.map((item) => {
                            const Icon = item.icon;
                            const active = isActive(item.href);

                            return (
                                <Link
                                    key={item.name}
                                    href={item.href}
                                    onClick={() => setSidebarOpen(false)}
                                    className={`flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition ${
                                        active
                                            ? 'bg-indigo-50 text-indigo-700'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                                    }`}
                                >
                                    <Icon className="h-4 w-4 shrink-0" />
                                    {item.name}
                                </Link>
                            );
                        })}

                        {accessControlNavigation.length > 0 && (
                            <div className="pt-4">
                                <p className="mb-1.5 px-3 text-[11px] font-semibold tracking-wider text-slate-400 uppercase">
                                    Access Control
                                </p>
                                <div className="space-y-1">
                                    {accessControlNavigation.map((item) => {
                                        const Icon = item.icon;
                                        const active = isActive(item.href);

                                        return (
                                            <Link
                                                key={item.name}
                                                href={item.href}
                                                onClick={() => setSidebarOpen(false)}
                                                className={`flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition ${
                                                    active
                                                        ? 'bg-indigo-50 text-indigo-700'
                                                        : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                                                }`}
                                            >
                                                <Icon className="h-4 w-4 shrink-0" />
                                                {item.name}
                                            </Link>
                                        );
                                    })}
                                </div>
                            </div>
                        )}
                    </nav>

                    <div className="border-t border-slate-200 p-4">
                        <div className="mb-3">
                            <p className="truncate text-sm font-medium text-slate-900">
                                {user?.name}
                            </p>
                            <p className="truncate text-xs text-slate-500">{user?.email}</p>
                            <div className="mt-1.5 flex flex-wrap gap-1">
                                {roleLabels.map((label) => (
                                    <span
                                        key={label}
                                        className="inline-block rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600"
                                    >
                                        {label}
                                    </span>
                                ))}
                            </div>
                        </div>
                        <Link
                            href="/logout"
                            method="post"
                            as="button"
                            className="flex w-full cursor-pointer items-center justify-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                        >
                            <LogOut className="h-4 w-4" />
                            Sign out
                        </Link>
                    </div>
                </aside>

                <div className="flex min-h-screen flex-col lg:pl-64">
                    <header className="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-slate-200 bg-white/95 px-4 backdrop-blur-sm sm:px-6 lg:px-8">
                        <div className="flex items-center gap-3">
                            <button
                                type="button"
                                className="rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden"
                                onClick={() => setSidebarOpen(true)}
                                aria-label="Open navigation"
                            >
                                <Menu className="h-5 w-5" />
                            </button>
                            <h1 className="text-lg font-semibold text-slate-900">{title}</h1>
                        </div>

                        <div className="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-600">
                            <Clock3 className="h-3.5 w-3.5 text-indigo-600" />
                            <span className="tabular-nums">{clock}</span>
                            <span className="hidden text-slate-400 sm:inline">IST</span>
                        </div>
                    </header>

                    <main className="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6 lg:px-8">
                        {props.flash.success && (
                            <div className="mb-5 flex items-center gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                                <CheckCircle2 className="h-4 w-4 shrink-0" />
                                <span>{props.flash.success}</span>
                            </div>
                        )}
                        {props.flash.error && (
                            <div className="mb-5 flex items-center gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                                <AlertCircle className="h-4 w-4 shrink-0" />
                                <span>{props.flash.error}</span>
                            </div>
                        )}

                        {children}
                    </main>
                </div>
            </div>
        </>
    );
}
