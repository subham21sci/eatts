import { Head } from '@inertiajs/react';
import { Clock3 } from 'lucide-react';
import type { ReactNode } from 'react';

interface AuthLayoutProps {
    title: string;
    subtitle?: string;
    children: ReactNode;
}

export function AuthLayout({ title, subtitle, children }: AuthLayoutProps) {
    return (
        <>
            <Head title={title} />
            <div className="flex min-h-screen flex-col items-center justify-center bg-slate-50 px-4 py-12">
                <div className="mb-8 flex items-center gap-3">
                    <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-sm">
                        <Clock3 className="h-5 w-5" />
                    </div>
                    <div>
                        <p className="text-base font-semibold tracking-tight text-slate-900">
                            EATTS
                        </p>
                        <p className="text-xs text-slate-500">
                            Employee Attendance &amp; Task Tracking
                        </p>
                    </div>
                </div>

                <div className="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
                    <div className="mb-6">
                        <h1 className="text-xl font-semibold text-slate-900">{title}</h1>
                        {subtitle && (
                            <p className="mt-1 text-sm text-slate-500">{subtitle}</p>
                        )}
                    </div>

                    {children}
                </div>

                <p className="mt-6 text-center text-xs text-slate-400">
                    Internal workspace &middot; Accounts are provisioned by your administrator
                </p>
            </div>
        </>
    );
}
