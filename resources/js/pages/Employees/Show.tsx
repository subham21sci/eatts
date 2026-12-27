import { Link, useForm, usePage } from '@inertiajs/react';
import { Pencil, ShieldCheck, UserX } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly, formatDateTime } from '@/lib/datetime';
import type { EmployeeDetail, SharedProps } from '@/types';

interface EmployeeShowProps {
    employee: EmployeeDetail;
    canUpdate: boolean;
    canDeactivate: boolean;
    canManageAccess?: boolean;
}

export default function EmployeeShow({
    employee,
    canUpdate,
    canDeactivate,
    canManageAccess = false,
}: EmployeeShowProps) {
    const { props } = usePage<SharedProps>();
    const displayTimezone = props.app.displayTimezone || 'Asia/Kolkata';

    const [showDeactivate, setShowDeactivate] = useState(false);
    const { data, setData, post, processing, errors } = useForm({
        reason: '',
    });

    const handleDeactivate = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(`/employees/${employee.id}/deactivate`, {
            onSuccess: () => setShowDeactivate(false),
        });
    };

    return (
        <AppLayout title={employee.name}>
            <div className="space-y-6">
                <Card className="p-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <div className="flex flex-wrap items-center gap-2.5">
                                <h2 className="text-xl font-semibold text-slate-900">
                                    {employee.name}
                                </h2>
                                <Badge tone={employee.is_active ? 'success' : 'danger'}>
                                    {employee.is_active ? 'Active' : 'Inactive'}
                                </Badge>
                                {employee.roles && employee.roles.length > 0
                                    ? employee.roles.map((r) => (
                                          <Badge
                                              key={r.name}
                                              tone={r.is_active ? 'info' : 'warning'}
                                          >
                                              {r.display_name}
                                              {!r.is_active ? ' (inactive)' : ''}
                                          </Badge>
                                      ))
                                    : employee.role && (
                                          <Badge tone="info">
                                              <span className="capitalize">{employee.role}</span>
                                          </Badge>
                                      )}
                            </div>
                            <p className="mt-1 text-sm text-slate-500">
                                {employee.email} &middot;{' '}
                                <span className="font-mono text-xs">{employee.employee_code}</span>
                            </p>
                        </div>

                        <div className="flex flex-wrap gap-2">
                            {canManageAccess && employee.user_id && (
                                <Link href={`/access-control/users/${employee.user_id}`}>
                                    <Button variant="secondary" size="sm">
                                        <ShieldCheck className="h-3.5 w-3.5" />
                                        Manage Access
                                    </Button>
                                </Link>
                            )}
                            {canUpdate && (
                                <Link href={`/employees/${employee.id}/edit`}>
                                    <Button variant="secondary" size="sm">
                                        <Pencil className="h-3.5 w-3.5" />
                                        Edit
                                    </Button>
                                </Link>
                            )}
                            {canDeactivate && (
                                <Button
                                    variant="danger"
                                    size="sm"
                                    onClick={() => setShowDeactivate(true)}
                                >
                                    <UserX className="h-3.5 w-3.5" />
                                    Deactivate
                                </Button>
                            )}
                        </div>
                    </div>

                    <dl className="mt-6 grid grid-cols-1 gap-4 border-t border-slate-100 pt-6 text-sm sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <dt className="text-xs text-slate-500">Department</dt>
                            <dd className="mt-1 font-medium text-slate-900">
                                {employee.department ? `${employee.department.name} (${employee.department.code})` : '—'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-slate-500">Job Title</dt>
                            <dd className="mt-1 font-medium text-slate-900">
                                {employee.job_title ?? '—'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-slate-500">Default Work Mode</dt>
                            <dd className="mt-1 capitalize font-medium text-slate-900">
                                {employee.default_work_mode}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-slate-500">Joined On</dt>
                            <dd className="mt-1 font-medium text-slate-900">
                                {formatDateOnly(employee.joined_on)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-slate-500">Reporting Manager</dt>
                            <dd className="mt-1 font-medium text-slate-900">
                                {employee.manager
                                    ? `${employee.manager.name} (${employee.manager.employee_code})`
                                    : '—'}
                            </dd>
                        </div>
                        {!employee.is_active && (
                            <div>
                                <dt className="text-xs text-slate-500">Deactivated At (IST)</dt>
                                <dd className="mt-1 font-medium text-rose-700">
                                    {formatDateTime(employee.deactivated_at, displayTimezone)}
                                </dd>
                            </div>
                        )}
                    </dl>
                </Card>

                {employee.direct_reports.length > 0 && (
                    <Card className="overflow-hidden">
                        <div className="border-b border-slate-200 px-6 py-4">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Direct Reports ({employee.direct_reports.length})
                            </h3>
                        </div>
                        <ul className="divide-y divide-slate-100">
                            {employee.direct_reports.map((report) => (
                                <li
                                    key={report.id}
                                    className="flex items-center justify-between px-6 py-3 text-sm"
                                >
                                    <div>
                                        <p className="font-medium text-slate-900">{report.name}</p>
                                        <p className="text-xs text-slate-500">
                                            {report.employee_code} &middot; {report.job_title ?? report.email}
                                        </p>
                                    </div>
                                    <Badge tone={report.is_active ? 'success' : 'danger'}>
                                        {report.is_active ? 'Active' : 'Inactive'}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}
            </div>

            {showDeactivate && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                    <Card className="w-full max-w-md p-6">
                        <h3 className="text-base font-semibold text-slate-900">
                            Deactivate {employee.name}?
                        </h3>
                        <p className="mt-2 text-sm text-slate-600">
                            This immediately revokes sign-in access and terminates active
                            sessions. Historical records are preserved and never deleted.
                        </p>

                        <form onSubmit={handleDeactivate} className="mt-4 space-y-4">
                            <div>
                                <Label htmlFor="reason">Reason (optional)</Label>
                                <textarea
                                    id="reason"
                                    rows={3}
                                    value={data.reason}
                                    onChange={(event) => setData('reason', event.target.value)}
                                    className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                                    placeholder="e.g., Offboarding completed"
                                />
                                <InputError message={errors.reason} />
                            </div>
                            <div className="flex justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() => setShowDeactivate(false)}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit" variant="danger" disabled={processing}>
                                    {processing ? 'Deactivating...' : 'Confirm Deactivation'}
                                </Button>
                            </div>
                        </form>
                    </Card>
                </div>
            )}
        </AppLayout>
    );
}
