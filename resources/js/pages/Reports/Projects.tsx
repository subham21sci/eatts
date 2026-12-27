import { router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { Label } from '@/components/Label';
import { ReportTabs } from '@/components/ReportTabs';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDuration } from '@/lib/datetime';
import type { ManagerOption } from '@/types';

interface ProjectReportRow {
    project_id: number;
    code: string;
    name: string;
    status: string;
    total_tasks: number;
    completed_tasks: number;
    pending_tasks: number;
    estimated_hours: number;
    actual_seconds: number;
    actual_hours: number;
}

interface ProjectReportProps {
    rows: ProjectReportRow[];
    projects: ManagerOption[];
    filters: { from: string; to: string; project_id: string };
    canExport: boolean;
}

export default function ProjectReport({
    rows,
    projects,
    filters,
    canExport,
}: ProjectReportProps) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [projectId, setProjectId] = useState(filters.project_id);

    const queryString = new URLSearchParams(
        Object.entries({ from, to, project_id: projectId }).filter(([, v]) => v !== ''),
    ).toString();

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/reports/projects',
            { from, to, project_id: projectId },
            { preserveState: true, replace: true },
        );
    };

    return (
        <AppLayout title="Project Reports">
            <ReportTabs />

            <div className="space-y-6">
                <Card className="p-4">
                    <form
                        onSubmit={handleFilter}
                        className="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-end"
                    >
                        <div className="md:col-span-3">
                            <Label htmlFor="from" className="text-xs">
                                Time From
                            </Label>
                            <Input
                                id="from"
                                type="date"
                                value={from}
                                onChange={(e) => setFrom(e.target.value)}
                                className="mt-1"
                            />
                        </div>
                        <div className="md:col-span-3">
                            <Label htmlFor="to" className="text-xs">
                                Time To
                            </Label>
                            <Input
                                id="to"
                                type="date"
                                value={to}
                                onChange={(e) => setTo(e.target.value)}
                                className="mt-1"
                            />
                        </div>
                        <div className="md:col-span-3">
                            <Label htmlFor="project_id" className="text-xs">
                                Project
                            </Label>
                            <select
                                id="project_id"
                                value={projectId}
                                onChange={(e) => setProjectId(e.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-700"
                            >
                                <option value="">All authorized projects</option>
                                {projects.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="flex gap-2 md:col-span-3">
                            <Button type="submit" size="sm" className="flex-1">
                                Apply
                            </Button>
                            {canExport && (
                                <a
                                    href={`/reports/projects/export${queryString ? `?${queryString}` : ''}`}
                                >
                                    <Button type="button" size="sm" variant="secondary">
                                        <Download className="h-3.5 w-3.5" />
                                        CSV
                                    </Button>
                                </a>
                            )}
                        </div>
                    </form>
                </Card>

                <Card className="overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead className="bg-slate-50 text-xs font-medium uppercase text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Project</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3 text-right">Total Tasks</th>
                                    <th className="px-4 py-3 text-right">Completed</th>
                                    <th className="px-4 py-3 text-right">Pending</th>
                                    <th className="px-4 py-3 text-right">Est. Hours</th>
                                    <th className="px-4 py-3 text-right">Actual Tracked</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {rows.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-10 text-center text-sm text-slate-500"
                                        >
                                            No projects available.
                                        </td>
                                    </tr>
                                ) : (
                                    rows.map((row) => (
                                        <tr key={row.project_id}>
                                            <td className="px-4 py-3">
                                                <div className="font-medium text-slate-900">
                                                    {row.name}
                                                </div>
                                                <div className="font-mono text-xs text-slate-500">
                                                    {row.code}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge tone="neutral">
                                                    <span className="capitalize">
                                                        {row.status.replace('_', ' ')}
                                                    </span>
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-right text-xs">
                                                {row.total_tasks}
                                            </td>
                                            <td className="px-4 py-3 text-right text-xs text-emerald-700">
                                                {row.completed_tasks}
                                            </td>
                                            <td className="px-4 py-3 text-right text-xs text-amber-700">
                                                {row.pending_tasks}
                                            </td>
                                            <td className="px-4 py-3 text-right font-mono text-xs text-slate-600">
                                                {row.estimated_hours.toFixed(2)}
                                            </td>
                                            <td className="px-4 py-3 text-right font-mono text-xs font-semibold text-indigo-700">
                                                {row.actual_hours.toFixed(2)}h (
                                                {formatDuration(row.actual_seconds)})
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </Card>
            </div>
        </AppLayout>
    );
}
