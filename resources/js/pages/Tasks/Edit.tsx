import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import type { SelectOption, TaskPriority } from '@/types';

interface TaskEditProps {
    task: {
        id: number;
        title: string;
        description: string;
        priority: TaskPriority;
        estimated_hours: string;
        due_date: string;
        project: { id: number; code: string; name: string };
    };
    priorities: SelectOption<TaskPriority>[];
}

export default function TaskEdit({ task, priorities }: TaskEditProps) {
    const { data, setData, put, processing, errors } = useForm({
        title: task.title,
        description: task.description,
        priority: task.priority,
        estimated_hours: task.estimated_hours,
        due_date: task.due_date,
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        put(`/tasks/${task.id}`);
    };

    return (
        <AppLayout title={`Edit Task — ${task.project.code}`}>
            <Card className="mx-auto max-w-3xl p-6">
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
                    </div>

                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-5">
                        <Link href={`/tasks/${task.id}`}>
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
