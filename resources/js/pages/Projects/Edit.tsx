import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import type { ProjectStatus, SelectOption } from '@/types';

interface ProjectEditProps {
    project: {
        id: number;
        code: string;
        name: string;
        client_name: string;
        description: string;
        status: ProjectStatus;
        starts_on: string;
        due_on: string;
    };
    statuses: SelectOption<ProjectStatus>[];
}

export default function ProjectEdit({ project, statuses }: ProjectEditProps) {
    const { data, setData, put, processing, errors } = useForm({
        code: project.code,
        name: project.name,
        client_name: project.client_name,
        description: project.description,
        status: project.status,
        starts_on: project.starts_on,
        due_on: project.due_on,
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        put(`/projects/${project.id}`);
    };

    return (
        <AppLayout title={`Edit ${project.code}`}>
            <Card className="mx-auto max-w-3xl p-6">
                <form onSubmit={handleSubmit} className="space-y-5">
                    <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="code">Project code</Label>
                            <Input
                                id="code"
                                required
                                value={data.code}
                                hasError={Boolean(errors.code)}
                                onChange={(e) => setData('code', e.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.code} />
                        </div>
                        <div>
                            <Label htmlFor="status">Status</Label>
                            <select
                                id="status"
                                value={data.status}
                                onChange={(e) => setData('status', e.target.value as ProjectStatus)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                {statuses.map((s) => (
                                    <option key={s.value} value={s.value}>
                                        {s.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.status} />
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="name">Project name</Label>
                            <Input
                                id="name"
                                required
                                value={data.name}
                                hasError={Boolean(errors.name)}
                                onChange={(e) => setData('name', e.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.name} />
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="client_name">Client name</Label>
                            <Input
                                id="client_name"
                                value={data.client_name}
                                hasError={Boolean(errors.client_name)}
                                onChange={(e) => setData('client_name', e.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.client_name} />
                        </div>
                        <div>
                            <Label htmlFor="starts_on">Start date</Label>
                            <Input
                                id="starts_on"
                                type="date"
                                value={data.starts_on}
                                hasError={Boolean(errors.starts_on)}
                                onChange={(e) => setData('starts_on', e.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.starts_on} />
                        </div>
                        <div>
                            <Label htmlFor="due_on">Expected completion</Label>
                            <Input
                                id="due_on"
                                type="date"
                                value={data.due_on}
                                hasError={Boolean(errors.due_on)}
                                onChange={(e) => setData('due_on', e.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.due_on} />
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="description">Description</Label>
                            <textarea
                                id="description"
                                rows={4}
                                value={data.description}
                                onChange={(e) => setData('description', e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            />
                            <InputError message={errors.description} />
                        </div>
                    </div>

                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-5">
                        <Link href={`/projects/${project.id}`}>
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
