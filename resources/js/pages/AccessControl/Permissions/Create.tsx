import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Info } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';

interface PermissionCreateProps {
    existingModules: string[];
}

export default function PermissionCreate({ existingModules }: PermissionCreateProps) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        display_name: '',
        module: '',
        description: '',
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/access-control/permissions');
    };

    const derivedModule = data.name.includes('.') ? data.name.split('.')[0] : '';

    return (
        <AppLayout title="Create Permission">
            <div className="mx-auto max-w-2xl space-y-5">
                <Link
                    href="/access-control/permissions"
                    className="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 hover:text-slate-900"
                >
                    <ArrowLeft className="h-4 w-4" />
                    Back to Permissions
                </Link>

                <div className="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
                    <Info className="mt-0.5 h-4 w-4 shrink-0" />
                    <span>
                        Creating a permission dynamically does <strong>not</strong> automatically
                        create a new application feature or backend authorization check. New
                        permissions only enforce access once referenced by a Policy, Gate, or
                        controller check.
                    </span>
                </div>

                <Card className="p-6">
                    <form onSubmit={handleSubmit} className="space-y-5">
                        <div>
                            <Label htmlFor="name">Technical name</Label>
                            <Input
                                id="name"
                                required
                                maxLength={120}
                                placeholder="payroll.export"
                                value={data.name}
                                hasError={Boolean(errors.name)}
                                onChange={(event) =>
                                    setData('name', event.target.value.toLowerCase())
                                }
                                className="mt-1 font-mono"
                            />
                            <p className="mt-1 text-xs text-slate-500">
                                Use the <code className="font-mono">module.action</code> convention
                                (lowercase letters, numbers, underscores). Immutable after creation.
                            </p>
                            <InputError message={errors.name} />
                        </div>

                        <div>
                            <Label htmlFor="display_name">Display name</Label>
                            <Input
                                id="display_name"
                                required
                                maxLength={120}
                                placeholder="Export Payroll"
                                value={data.display_name}
                                hasError={Boolean(errors.display_name)}
                                onChange={(event) => setData('display_name', event.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.display_name} />
                        </div>

                        <div>
                            <Label htmlFor="module">Module (optional)</Label>
                            <Input
                                id="module"
                                list="existing-modules"
                                maxLength={60}
                                placeholder={derivedModule || 'e.g. reports'}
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
                            <p className="mt-1 text-xs text-slate-500">
                                Leave blank to automatically use{' '}
                                <code className="font-mono">{derivedModule || 'prefix'}</code>{' '}
                                from the technical name.
                            </p>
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
                                placeholder="Explain what backend capability this permission authorizes..."
                            />
                            <InputError message={errors.description} />
                        </div>

                        <div className="flex items-center justify-end gap-3 border-t border-slate-100 pt-4">
                            <Link href="/access-control/permissions">
                                <Button variant="secondary">Cancel</Button>
                            </Link>
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Creating...' : 'Create Permission'}
                            </Button>
                        </div>
                    </form>
                </Card>
            </div>
        </AppLayout>
    );
}
