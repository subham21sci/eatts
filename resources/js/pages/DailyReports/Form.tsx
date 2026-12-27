import { Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';
import type { ManagerOption } from '@/types';

interface ReportFormData {
    id: number;
    work_date: string;
    completed_work: string;
    work_in_progress: string;
    pending_work: string;
    blockers: string;
    notes: string;
    status: string;
    tasks: Array<{ task_id: number; summary: string }>;
}

interface DailyReportFormProps {
    report: ReportFormData | null;
    defaultWorkDate: string;
    availableTasks: ManagerOption[];
}

export default function DailyReportForm({
    report,
    defaultWorkDate,
    availableTasks,
}: DailyReportFormProps) {
    const isEdit = report !== null;

    const form = useForm({
        work_date: report?.work_date ?? defaultWorkDate,
        completed_work: report?.completed_work ?? '',
        work_in_progress: report?.work_in_progress ?? '',
        pending_work: report?.pending_work ?? '',
        blockers: report?.blockers ?? '',
        notes: report?.notes ?? '',
        tasks: (report?.tasks ?? []).map((t) => ({
            task_id: String(t.task_id),
            summary: t.summary,
        })),
    });

    const addTaskRow = () => {
        if (availableTasks.length === 0) return;
        form.setData('tasks', [
            ...form.data.tasks,
            { task_id: String(availableTasks[0].id), summary: '' },
        ]);
    };

    const removeTaskRow = (index: number) => {
        form.setData(
            'tasks',
            form.data.tasks.filter((_, i) => i !== index),
        );
    };

    const updateTaskRow = (index: number, field: 'task_id' | 'summary', value: string) => {
        const next = form.data.tasks.map((row, i) =>
            i === index ? { ...row, [field]: value } : row,
        );
        form.setData('tasks', next);
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (isEdit) {
            form.put(`/daily-reports/${report.id}`);
        } else {
            form.post('/daily-reports');
        }
    };

    return (
        <AppLayout title={isEdit ? `Edit Report — ${report.work_date}` : 'New Daily Work Report'}>
            <Card className="mx-auto max-w-4xl p-6">
                <form onSubmit={handleSubmit} className="space-y-5">
                    <div className="max-w-xs">
                        <Label htmlFor="work_date">Work Date (IST)</Label>
                        <Input
                            id="work_date"
                            type="date"
                            required
                            disabled={isEdit}
                            value={form.data.work_date}
                            hasError={Boolean(form.errors.work_date)}
                            onChange={(e) => form.setData('work_date', e.target.value)}
                            className="mt-1"
                        />
                        <InputError message={form.errors.work_date} />
                    </div>

                    <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                        <div>
                            <Label htmlFor="completed_work">Completed work</Label>
                            <textarea
                                id="completed_work"
                                rows={4}
                                value={form.data.completed_work}
                                onChange={(e) => form.setData('completed_work', e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                            />
                        </div>
                        <div>
                            <Label htmlFor="work_in_progress">Work in progress</Label>
                            <textarea
                                id="work_in_progress"
                                rows={4}
                                value={form.data.work_in_progress}
                                onChange={(e) => form.setData('work_in_progress', e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                            />
                        </div>
                        <div>
                            <Label htmlFor="pending_work">Pending work</Label>
                            <textarea
                                id="pending_work"
                                rows={3}
                                value={form.data.pending_work}
                                onChange={(e) => form.setData('pending_work', e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                            />
                        </div>
                        <div>
                            <Label htmlFor="blockers">Blockers</Label>
                            <textarea
                                id="blockers"
                                rows={3}
                                value={form.data.blockers}
                                onChange={(e) => form.setData('blockers', e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                            />
                        </div>
                        <div className="md:col-span-2">
                            <Label htmlFor="notes">
                                Additional notes (meetings, discussions, training, admin work)
                            </Label>
                            <textarea
                                id="notes"
                                rows={3}
                                value={form.data.notes}
                                onChange={(e) => form.setData('notes', e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                            />
                        </div>
                    </div>

                    <div className="border-t border-slate-200 pt-5">
                        <div className="mb-3 flex items-center justify-between">
                            <Label>Related tasks (optional)</Label>
                            {availableTasks.length > 0 && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="secondary"
                                    onClick={addTaskRow}
                                >
                                    <Plus className="h-3.5 w-3.5" />
                                    Link Task
                                </Button>
                            )}
                        </div>
                        {form.data.tasks.length === 0 ? (
                            <p className="text-xs text-slate-500">
                                No tasks linked. Non-task work can be recorded in the fields above.
                            </p>
                        ) : (
                            <div className="space-y-3">
                                {form.data.tasks.map((row, index) => (
                                    <div
                                        key={index}
                                        className="flex flex-col gap-2 rounded-lg bg-slate-50 p-3 sm:flex-row sm:items-center"
                                    >
                                        <select
                                            value={row.task_id}
                                            onChange={(e) =>
                                                updateTaskRow(index, 'task_id', e.target.value)
                                            }
                                            className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-700 sm:w-64"
                                        >
                                            {availableTasks.map((t) => (
                                                <option key={t.id} value={t.id}>
                                                    {t.label}
                                                </option>
                                            ))}
                                        </select>
                                        <Input
                                            value={row.summary}
                                            onChange={(e) =>
                                                updateTaskRow(index, 'summary', e.target.value)
                                            }
                                            placeholder="Brief summary of work on this task..."
                                            className="flex-1"
                                        />
                                        <button
                                            type="button"
                                            onClick={() => removeTaskRow(index)}
                                            className="cursor-pointer rounded p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600"
                                        >
                                            <Trash2 className="h-4 w-4" />
                                        </button>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-5">
                        <Link href={isEdit ? `/daily-reports/${report.id}` : '/daily-reports'}>
                            <Button variant="secondary">Cancel</Button>
                        </Link>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? 'Saving...' : 'Save Draft'}
                        </Button>
                    </div>
                </form>
            </Card>
        </AppLayout>
    );
}
