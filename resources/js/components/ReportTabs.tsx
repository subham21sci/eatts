import { Link, usePage } from '@inertiajs/react';

const tabs = [
    { label: 'Attendance', href: '/reports/attendance' },
    { label: 'Task Time', href: '/reports/time-tracking' },
    { label: 'Projects', href: '/reports/projects' },
    { label: 'Reconciliation', href: '/reports/reconciliation' },
];

export function ReportTabs() {
    const { url } = usePage();

    return (
        <div className="mb-5 flex flex-wrap gap-2 border-b border-slate-200 pb-3">
            {tabs.map((tab) => {
                const active = url.startsWith(tab.href);

                return (
                    <Link
                        key={tab.href}
                        href={tab.href}
                        className={`rounded-lg px-3.5 py-1.5 text-sm font-medium transition ${
                            active
                                ? 'bg-indigo-600 text-white shadow-xs'
                                : 'bg-white text-slate-600 ring-1 ring-inset ring-slate-200 hover:bg-slate-50'
                        }`}
                    >
                        {tab.label}
                    </Link>
                );
            })}
        </div>
    );
}
