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

interface PermissionEditProps {
    permission: {
        id: number;
        name: string;
        display_name: string;
        module: string;
        description: string;
        guard_name: string;
        is_active: boolean;
        is_system: boolean;
    };
    existingModules: string[];
}

export default function PermissionEdit({ permission, existingModules }: PermissionEditProps) {
    const { data, setData, put, processing, errors } = useForm({
        display_name: permission.display_name,
        module: permission.module,
        description: permission.description,
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        put(`/access-control/permissions/${permission.id}`);
    };

    return (
        <AppLayout title={`Edit Permission: ${permission.display_name}`}>
            <div className="mx-auto max-w-2xl space-y-5">
                <Link
                    href={`/access-control/permissions/${permission.id}`}
                    className="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 hover:text-slate-900"
                >
                    <ArrowLeft className="h-4 w-4" />
                    Back to Permission Details
                </Link>

                <Card className="p-6">
                    <div className="mb-5 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 className="text-base font-semibold text-slate-900">
                                Edit Permission Metadata
                            </h2>
                            <p className="mt-1 text-sm text-slate-500">
                                Technical permission name and guard remain immutable after creation.
                            </p>
                        </div>
                        <div className="flex items-center gap-2">
                            {permission.is_system && (
                                <Badge tone="neutral">
                                    <Lock className="mr-1 h-3 w-3" />
                                    System
                                </Badge>
                            )}
                            <Badge tone={permission.is_active ? 'success' : 'danger'}>
                                {permission.is_active ? 'Active' : 'Inactive'}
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
                                    {permission.name}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs font-medium text-slate-500">
                                    Guard (immutable)
                                </p>
                                <p className="mt-1 font-mono text-sm font-medium text-slate-800">
                                    {permission.guard_name}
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
                            <Label htmlFor="module">Module</Label>
                            <Input
                                id="module"
                                required
                                list="existing-modules"
                                maxLength={60}
                                value={data.module}
                                hasError={Boolean(errors.module)}
                                onChange={(event) =>
                                    setData('module', event.target.value.toLowerCase())
                                }
                                className="mt-1 font-mono"
                            />
                            <datalist id="existing-modules">
                                {existingModules.map((mod) => (
                                    <option key={mod} value={mod} />
                                ))}
                            </datalist>
                            <InputError message={errors.module} />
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
                            <Link href={`/access-control/permissions/${permission.id}`}>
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
