import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Lock } from 'lucide-react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/Badge';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';

interface RoleEditProps {
    role: {
        id: number;
        name: string;
        display_name: string;
        description: string;
        guard_name: string;
        is_active: boolean;
        is_system: boolean;
        is_super_admin: boolean;
    };
}

export default function RoleEdit({ role }: RoleEditProps) {
    const { data, setData, put, processing, errors } = useForm({
        display_name: role.display_name,
        description: role.description,
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        put(`/access-control/roles/${role.id}`);
    };

    return (
        <AppLayout title={`Edit Role: ${role.display_name}`}>
            <div className="mx-auto max-w-2xl space-y-5">
                <Link
                    href={`/access-control/roles/${role.id}`}
                    className="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 hover:text-slate-900"
                >
                    <ArrowLeft className="h-4 w-4" />
                    Back to Role Details
                </Link>

                <Card className="p-6">
                    <div className="mb-5 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 className="text-base font-semibold text-slate-900">
                                Edit Role Metadata
                            </h2>
                            <p className="mt-1 text-sm text-slate-500">
                                Technical name and guard name are immutable after creation.
                            </p>
                        </div>
                        <div className="flex items-center gap-2">
                            {role.is_system && (
                                <Badge tone="neutral">
                                    <Lock className="mr-1 h-3 w-3" />
                                    System
                                </Badge>
                            )}
                            <Badge tone={role.is_active ? 'success' : 'danger'}>
                                {role.is_active ? 'Active' : 'Inactive'}
                            </Badge>
                        </div>
                    </div>

                    <form onSubmit={handleSubmit} className="space-y-5">
                        <div className="grid grid-cols-1 gap-4 rounded-lg border border-slate-200 bg-slate-50 p-4 sm:grid-cols-2">
                            <div>
                                <p className="text-xs font-medium text-slate-500">
                                    Technical name (immutable)
                                </p>
                                <p className="mt-1 font-mono text-sm font-medium text-slate-800">
                                    {role.name}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs font-medium text-slate-500">
                                    Guard (immutable)
                                </p>
                                <p className="mt-1 font-mono text-sm font-medium text-slate-800">
                                    {role.guard_name}
                                </p>
                            </div>
                        </div>

                        <div>
                            <Label htmlFor="display_name">Display name</Label>
                            <Input
                                id="display_name"
                                required
                                maxLength={120}
                                value={data.display_name}
                                hasError={Boolean(errors.display_name)}
                                onChange={(event) => setData('display_name', event.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.display_name} />
                        </div>

                        <div>
                            <Label htmlFor="description">Description (optional)</Label>
                            <textarea
                                id="description"
                                rows={3}
                                maxLength={1000}
                                value={data.description}
                                onChange={(event) => setData('description', event.target.value)}
                                className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 focus:outline-none"
                            />
                            <InputError message={errors.description} />
                        </div>

                        <div className="flex items-center justify-end gap-3 border-t border-slate-100 pt-4">
                            <Link href={`/access-control/roles/${role.id}`}>
                                <Button variant="secondary">Cancel</Button>
                            </Link>
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Saving...' : 'Save Changes'}
                            </Button>
                        </div>
                    </form>
                </Card>
            </div>
        </AppLayout>
    );
}
