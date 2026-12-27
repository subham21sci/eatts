import { Link, usePage } from '@inertiajs/react';
import { Briefcase, Building2, CalendarDays, ShieldCheck, UserCheck } from 'lucide-react';
import { Badge } from '@/components/Badge';
import { Card } from '@/components/Card';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime } from '@/lib/datetime';
import type { SharedProps, WorkMode } from '@/types';

interface MetricCard {
    label: string;
    value: number;
    hint: string;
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

interface DashboardProps {
    metrics: MetricCard[];
    profile: DashboardProfile | null;
    serverUtcNow: string;
}

export default function Dashboard({ metrics, profile, serverUtcNow }: DashboardProps) {
    const { props } = usePage<SharedProps>();
    const user = props.auth.user;
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    return (
        <AppLayout title="Dashboard">
            <div className="space-y-6">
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

                {metrics.length > 0 && (
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {metrics.map((metric) => (
                            <Card key={metric.label} className="p-5">
                                <p className="text-xs font-medium uppercase tracking-wide text-slate-500">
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

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <Card className="p-6">
                        <div className="mb-4 flex items-center justify-between">
                            <h3 className="text-base font-semibold text-slate-900">
                                Employee Profile
                            </h3>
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
                            <dl className="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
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
                                <div className="sm:col-span-2">
                                    <dt className="text-xs text-slate-500">Default Work Mode</dt>
                                    <dd className="mt-1">
                                        <Badge tone={profile.default_work_mode === 'remote' ? 'info' : 'neutral'}>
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

                    <Card className="p-6">
                        <div className="mb-3 flex items-center gap-2">
                            <ShieldCheck className="h-5 w-5 text-indigo-600" />
                            <h3 className="text-base font-semibold text-slate-900">
                                Upcoming Modules
                            </h3>
                        </div>
                        <p className="text-sm text-slate-600">
                            Weekend 1 establishes authentication, role-based permissions, the
                            employee foundation, active-account enforcement, UTC/IST time
                            handling, and append-only audit logging.
                        </p>
                        <ul className="mt-4 space-y-2 text-sm text-slate-500">
                            <li>&bull; Attendance &amp; break management (next phase)</li>
                            <li>&bull; Projects &amp; task assignments (planned)</li>
                            <li>&bull; Server-authoritative task timers (planned)</li>
                            <li>&bull; Daily reports, approvals &amp; analytics (planned)</li>
                        </ul>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
