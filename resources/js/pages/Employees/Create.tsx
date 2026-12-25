import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import type {
    DepartmentOption,
    ManagerOption,
    RoleName,
    SelectOption,
    WorkMode,
} from '@/types';

interface EmployeeCreateProps {
    departments: DepartmentOption[];
    managers: ManagerOption[];
    roles: SelectOption<RoleName>[];
    workModes: SelectOption<WorkMode>[];
}

export default function EmployeeCreate({
    departments,
    managers,
    roles,
    workModes,
}: EmployeeCreateProps) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
        password: '',
        role: 'employee' as RoleName,
        employee_code: '',
        department_id: '',
        manager_id: '',
        job_title: '',
        default_work_mode: 'office' as WorkMode,
        joined_on: '',
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/employees');
    };

    return (
        <AppLayout title="Create Employee">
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
                            <Label htmlFor="password">Temporary password</Label>
                            <Input
                                id="password"
                                type="password"
                                autoComplete="new-password"
                                required
                                value={data.password}
                                hasError={Boolean(errors.password)}
                                onChange={(event) => setData('password', event.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.password} />
                        </div>

                        <div>
                            <Label htmlFor="employee_code">Employee code</Label>
                            <Input
                                id="employee_code"
                                required
                                placeholder="EMP-0004"
                                value={data.employee_code}
                                hasError={Boolean(errors.employee_code)}
                                onChange={(event) => setData('employee_code', event.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.employee_code} />
                        </div>

                        <div>
                            <Label htmlFor="role">Role</Label>
                            <select
                                id="role"
                                value={data.role}
                                onChange={(event) =>
                                    setData('role', event.target.value as RoleName)
                                }
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                {roles.map((role) => (
                                    <option key={role.value} value={role.value}>
                                        {role.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.role} />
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
                        <Link href="/employees">
                            <Button variant="secondary">Cancel</Button>
                        </Link>
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Creating...' : 'Create Employee'}
                        </Button>
                    </div>
                </form>
            </Card>
        </AppLayout>
    );
}
