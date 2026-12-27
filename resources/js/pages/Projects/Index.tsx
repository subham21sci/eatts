import { Link, router } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { AppLayout } from '@/layouts/AppLayout';
import { formatDateOnly } from '@/lib/datetime';
import type { Paginated, ProjectListItem, ProjectStatus, SelectOption } from '@/types';

interface ProjectsIndexProps {
    projects: Paginated<ProjectListItem>;
    filters: { search: string; status: string; include_archived: boolean };
    statuses: SelectOption<ProjectStatus>[];
    canCreate: boolean;
}

function projectStatusTone(status: ProjectStatus) {
    if (status === 'active') return 'success';
    if (status === 'on_hold') return 'warning';
    if (status === 'completed') return 'info';
    if (status === 'archived') return 'danger';
    return 'neutral';
}

export default function ProjectsIndex({
    projects,
    filters,
    statuses,
    canCreate,
}: ProjectsIndexProps) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [includeArchived, setIncludeArchived] = useState(filters.include_archived);

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/projects',
            { search, status, include_archived: includeArchived ? 1 : undefined },
            { preserveState: true, replace: true },
        );
    };

    const handleReset = () => {
        setSearch('');
        setStatus('');
        setIncludeArchived(false);
        router.get('/projects', {}, { replace: true });
    };

    return (
        <AppLayout title="Projects">
            <div className="space-y-5">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <p className="text-sm text-slate-500">
                        Showing {projects.from ?? 0}–{projects.to ?? 0} of {projects.total}{' '}
                        authorized projects.
                    </p>
                    {canCreate && (
                        <Link href="/projects/create">
                            <Button>
                                <Plus className="h-4 w-4" />
                                New Project
                            </Button>
                        </Link>
                    )}
                </div>

                <Card className="p-4">
                    <form
                        onSubmit={handleFilter}
                        className="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-center"
                    >
                        <div className="relative md:col-span-5">
                            <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search code, name, or client..."
                                className="pl-9"
                            />
                        </div>
                        <div className="md:col-span-2">
                            <select
                                value={status}
                                onChange={(e) => setStatus(e.target.value)}
                                className="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            >
                                <option value="">Active &amp; open</option>
                                {statuses.map((s) => (
                                    <option key={s.value} value={s.value}>
                                        {s.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <label className="flex cursor-pointer items-center gap-2 text-xs text-slate-600 md:col-span-2">
                            <input
                                type="checkbox"
                                checked={includeArchived}
                                disabled={status !== ''}
                                onChange={(e) => {
                                    const checked = e.target.checked;
                                    setIncludeArchived(checked);
                                    router.get(
                                        '/projects',
                                        {
                                            search,
                                            status,
                                            include_archived: checked ? 1 : undefined,
                                        },
                                        { preserveState: true, replace: true },
                                    );
                                }}
                                className="h-4 w-4 rounded border-slate-300 text-indigo-600"
                            />
                            Show archived
                        </label>
                        <div className="flex gap-2 md:col-span-3">
                            <Button type="submit" className="flex-1">
                                Filter
                            </Button>
                            <Button type="button" variant="secondary" onClick={handleReset}>
                                Reset
                            </Button>
                        </div>
                    </form>
                </Card>

                <Card className="overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead className="bg-slate-50 text-xs font-medium uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Code</th>
                                    <th className="px-4 py-3">Project</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3">Due Date</th>
                                    <th className="px-4 py-3">Members</th>
                                    <th className="px-4 py-3">Tasks</th>
                                    <th className="px-4 py-3 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {projects.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-10 text-center text-sm text-slate-500"
                                        >
                                            No projects available.
                                        </td>
                                    </tr>
                                ) : (
                                    projects.data.map((project) => (
                                        <tr key={project.id} className="hover:bg-slate-50/70">
                                            <td className="whitespace-nowrap px-4 py-3 font-mono text-xs font-medium text-slate-700">
                                                {project.code}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="font-medium text-slate-900">
                                                    {project.name}
                                                </div>
                                                <div className="text-xs text-slate-500">
                                                    {project.client_name ?? 'Internal'}
                                                </div>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3">
                                                <Badge tone={projectStatusTone(project.status)}>
                                                    <span className="capitalize">
                                                        {project.status.replace('_', ' ')}
                                                    </span>
                                                </Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {formatDateOnly(project.due_on)}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-700">
                                                {project.members_count}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                                {project.open_tasks_count} open /{' '}
                                                {project.completed_tasks_count} done
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-right">
                                                <Link
                                                    href={`/projects/${project.id}`}
                                                    className="text-xs font-medium text-indigo-600 hover:text-indigo-500"
                                                >
                                                    View
                                                </Link>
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
