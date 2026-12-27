import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/Button';
import { Card } from '@/components/Card';
import { Input } from '@/components/Input';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AppLayout } from '@/layouts/AppLayout';

export default function RoleCreate() {
    const { data, setData, post, processing, errors } = useForm({
        display_name: '',
        name: '',
        description: '',
    });

    const handleDisplayNameChange = (value: string) => {
        setData('display_name', value);
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/access-control/roles');
    };

    return (
        <AppLayout title="Create Role">
            <div className="mx-auto max-w-2xl space-y-5">
                <Link
                    href="/access-control/roles"
                    className="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 hover:text-slate-900"
                >
                    <ArrowLeft className="h-4 w-4" />
                    Back to Roles
                </Link>

                <Card className="p-6">
                    <div className="mb-5">
                        <h2 className="text-base font-semibold text-slate-900">New Dynamic Role</h2>
                        <p className="mt-1 text-sm text-slate-500">
                            New roles start active as non-system roles. You can assign permissions
                            grouped by module right after creation.
                        </p>
                    </div>

                    <form onSubmit={handleSubmit} className="space-y-5">
                        <div>
                            <Label htmlFor="display_name">Display name</Label>
                            <Input
                                id="display_name"
                                required
                                maxLength={120}
                                placeholder="HR Coordinator"
                                value={data.display_name}
                                hasError={Boolean(errors.display_name)}
                                onChange={(event) => handleDisplayNameChange(event.target.value)}
                                className="mt-1"
                            />
                            <InputError message={errors.display_name} />
                        </div>

                        <div>
                            <Label htmlFor="name">Technical name</Label>
                            <Input
                                id="name"
                                required
                                maxLength={80}
                                placeholder="hr_coordinator"
                                value={data.name}
                                hasError={Boolean(errors.name)}
                                onChange={(event) =>
                                    setData('name', event.target.value.toLowerCase())
                                }
                                className="mt-1 font-mono"
                            />
                            <p className="mt-1 text-xs text-slate-500">
                                Lowercase letters, numbers, and underscores only (must start with a
                                letter). This identifier is immutable after creation and cannot
                                match reserved system roles.
                            </p>
                            <InputError message={errors.name} />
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
                                placeholder="Summarize what access this role is intended to grant..."
                            />
                            <InputError message={errors.description} />
                        </div>

                        <div className="flex items-center justify-end gap-3 border-t border-slate-100 pt-4">
                            <Link href="/access-control/roles">
                                <Button variant="secondary">Cancel</Button>
                            </Link>
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Creating...' : 'Create Role'}
                            </Button>
                        </div>
                    </form>
                </Card>
            </div>
        </AppLayout>
    );
}
