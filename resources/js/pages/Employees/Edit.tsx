import { Link, useForm } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import type {
    DepartmentOption,
    EmployeeRoleBadge,
    ManagerOption,
    SelectOption,
    WorkMode,
} from '@/types';

interface EmployeeEditFormData {
    id: number;
    user_id: number;
    name: string;
    email: string;
    roles: EmployeeRoleBadge[];
    employee_code: string;
    department_id: number | null;
    manager_id: number | null;
    job_title: string;
    default_work_mode: WorkMode;
    joined_on: string;
    is_active: boolean;
}

interface EmployeeEditProps {
    employee: EmployeeEditFormData;
    departments: DepartmentOption[];
    managers: ManagerOption[];
    workModes: SelectOption<WorkMode>[];
    canManageAccess: boolean;
}

export default function EmployeeEdit({
    employee,
    departments,
    managers,
    workModes,
    canManageAccess,
}: EmployeeEditProps) {
    const { data, setData, put, processing, errors } = useForm({
        name: employee.name,
        email: employee.email,
        employee_code: employee.employee_code,
        department_id: employee.department_id ? String(employee.department_id) : '',
        manager_id: employee.manager_id ? String(employee.manager_id) : '',
        job_title: employee.job_title,
        default_work_mode: employee.default_work_mode,
        joined_on: employee.joined_on,
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        put(`/employees/${employee.id}`);
    };

    return (
        <AppLayout title={`Edit ${employee.employee_code}`}>
            <Card className="mx-auto max-w-3xl p-6">
                <form onSubmit={handleSubmit} className="space-y-6">
                    <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="name">Full name</Label>
                            <Input
                                id="name"
                                required
                                value={data.name}
                                hasError={Boolean(errors.name)}
                                onChange={(event) => setData('name', event.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.name} />
                        </div>

                        <div>
                            <Label htmlFor="email">Work email</Label>
                            <Input
                                id="email"
                                type="email"
                                required
                                value={data.email}
                                hasError={Boolean(errors.email)}
                                onChange={(event) => setData('email', event.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.email} />
                        </div>

                        <div>
                            <Label htmlFor="employee_code">Employee code</Label>
                            <Input
                                id="employee_code"
                                required
                                value={data.employee_code}
                                hasError={Boolean(errors.employee_code)}
                                onChange={(event) => setData('employee_code', event.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.employee_code} />
                        </div>

                        <div>
                            <Label>Assigned roles (managed via User Access)</Label>
                            <div className="mt-1 flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">
                                {employee.roles.length === 0 ? (
                                    <span className="text-xs text-slate-500">No roles assigned</span>
                                ) : (
                                    employee.roles.map((role) => (
                                        <Badge
                                            key={role.name}
                                            tone={role.is_active ? 'info' : 'warning'}
                                        >
                                            {role.display_name}
                                            {!role.is_active ? ' (inactive)' : ''}
                                        </Badge>
                                    ))
                                )}
                                {canManageAccess && (
                                    <Link
                                        href={`/access-control/users/${employee.user_id}`}
                                        className="ml-auto inline-flex items-center gap-1 text-xs font-medium text-indigo-600 hover:text-indigo-500"
                                    >
                                        <ShieldCheck className="h-3.5 w-3.5" />
                                        Manage Access
                                    </Link>
                                )}
                            </div>
                        </div>

                        <div>
                            <Label htmlFor="default_work_mode">Default work mode</Label>
                            <select
                                id="default_work_mode"
                                value={data.default_work_mode}
                                onChange={(event) =>
                                    setData('default_work_mode', event.target.value as WorkMode)
                                }
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                {workModes.map((mode) => (
                                    <option key={mode.value} value={mode.value}>
                                        {mode.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.default_work_mode} />
                        </div>

                        <div>
                            <Label htmlFor="department_id">Department</Label>
                            <select
                                id="department_id"
                                value={data.department_id}
                                onChange={(event) => setData('department_id', event.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                <option value="">Unassigned</option>
                                {departments.map((department) => (
                                    <option key={department.id} value={department.id}>
                                        {department.name} ({department.code})
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.department_id} />
                        </div>

                        <div>
                            <Label htmlFor="manager_id">Reporting manager</Label>
                            <select
                                id="manager_id"
                                value={data.manager_id}
                                onChange={(event) => setData('manager_id', event.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                <option value="">None</option>
                                {managers.map((manager) => (
                                    <option key={manager.id} value={manager.id}>
                                        {manager.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.manager_id} />
                        </div>

                        <div>
                            <Label htmlFor="job_title">Job title</Label>
                            <Input
                                id="job_title"
                                value={data.job_title}
                                hasError={Boolean(errors.job_title)}
                                onChange={(event) => setData('job_title', event.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.job_title} />
                        </div>

                        <div>
                            <Label htmlFor="joined_on">Joined on</Label>
                            <Input
                                id="joined_on"
                                type="date"
                                value={data.joined_on}
                                hasError={Boolean(errors.joined_on)}
                                onChange={(event) => setData('joined_on', event.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.joined_on} />
                        </div>
                    </div>

                    <div className="flex items-center justify-end gap-3 border-t border-slate-200 pt-5">
                        <Link href={`/employees/${employee.id}`}>
                            <Button variant="secondary">Cancel</Button>
                        </Link>
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Saving...' : 'Save Changes'}
                        </Button>
                    </div>
                </form>
            </Card>
        </AppLayout>
    );
}
