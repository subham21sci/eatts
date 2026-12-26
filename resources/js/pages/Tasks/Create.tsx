import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import type { ManagerOption, SelectOption, TaskPriority } from '@/types';

interface TaskCreateProps {
    project: { id: number; code: string; name: string };
    members: ManagerOption[];
    priorities: SelectOption<TaskPriority>[];
}

export default function TaskCreate({ project, members, priorities }: TaskCreateProps) {
    const { data, setData, post, processing, errors } = useForm({
        title: '',
        description: '',
        priority: 'medium' as TaskPriority,
        estimated_hours: '',
        due_date: '',
        assignee_ids: [] as number[],
    });

    const toggleAssignee = (employeeId: number) => {
        const exists = data.assignee_ids.includes(employeeId);
        setData(
            'assignee_ids',
            exists
                ? data.assignee_ids.filter((id) => id !== employeeId)
                : [...data.assignee_ids, employeeId],
        );
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(`/projects/${project.id}/tasks`);
    };

    return (
        <AppLayout title={`New Task — ${project.code}`}>
            <Card className="mx-auto max-w-3xl p-6">
                <p className="mb-5 text-sm text-slate-500">
                    Creating task under <strong className="text-slate-800">{project.name}</strong> (
                    {project.code}). Only active project members can be assigned.
                </p>

                <form onSubmit={handleSubmit} className="space-y-5">
                    <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <Label htmlFor="title">Task title</Label>
                            <Input
                                id="title"
                                required
                                value={data.title}
                                hasError={Boolean(errors.title)}
                                onChange={(e) => setData('title', e.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.title} />
                        </div>

                        <div>
                            <Label htmlFor="priority">Priority</Label>
                            <select
                                id="priority"
                                value={data.priority}
                                onChange={(e) => setData('priority', e.target.value as TaskPriority)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
                            >
                                {priorities.map((p) => (
                                    <option key={p.value} value={p.value}>
                                        {p.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.priority} />
                        </div>

                        <div>
                            <Label htmlFor="estimated_hours">Estimated hours</Label>
                            <Input
                                id="estimated_hours"
                                type="number"
                                step="0.25"
                                min="0.25"
                                value={data.estimated_hours}
                                hasError={Boolean(errors.estimated_hours)}
                                onChange={(e) => setData('estimated_hours', e.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.estimated_hours} />
                        </div>

                        <div>
                            <Label htmlFor="due_date">Due date</Label>
                            <Input
                                id="due_date"
                                type="date"
                                value={data.due_date}
                                hasError={Boolean(errors.due_date)}
                                onChange={(e) => setData('due_date', e.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.due_date} />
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

                        <div className="sm:col-span-2">
                            <Label>Assign to project members</Label>
                            {members.length === 0 ? (
                                <p className="mt-1 text-xs text-slate-500">
                                    No active members in this project yet.
                                </p>
                            ) : (
                                <div className="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    {members.map((member) => (
                                        <label
                                            key={member.id}
                                            className="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm hover:bg-slate-50"
                                        >
                                            <input
                                                type="checkbox"
                                                checked={data.assignee_ids.includes(member.id)}
                                                onChange={() => toggleAssignee(member.id)}
                                                className="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                            />
                                            <span>{member.label}</span>
                                        </label>
                                    ))}
                                </div>
                            )}
                            <InputError message={errors.assignee_ids} />
                        </div>
                    </div>

                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-5">
                        <Link href={`/projects/${project.id}`}>
                            <Button variant="secondary">Cancel</Button>
                        </Link>
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Creating...' : 'Create Task'}
                        </Button>
                    </div>
                </form>
            </Card>
        </AppLayout>
    );
}
