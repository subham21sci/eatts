import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/Button';
import { Input } from '@/components/Input';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AuthLayout } from '@/layouts/AuthLayout';

interface LoginProps {
    status: string | null;
    canResetPassword: boolean;
}

export default function Login({ status, canResetPassword }: LoginProps) {
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/login', {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AuthLayout
            title="Sign in"
            subtitle="Enter your work email and password to continue."
        >
            {status && (
                <div className="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">
                    {status}
                </div>
            )}

            <form onSubmit={handleSubmit} className="space-y-4">
                <div>
                    <Label htmlFor="email">Email address</Label>
                    <Input
                        id="email"
                        type="email"
                        name="email"
                        autoComplete="username"
                        autoFocus
                        required
                        value={data.email}
                        hasError={Boolean(errors.email)}
                        onChange={(event) => setData('email', event.target.value)}
                        className="mt-1"
                    />
                    <InputError message={errors.email} />
                </div>

                <div>
                    <div className="flex items-center justify-between">
                        <Label htmlFor="password">Password</Label>
                        {canResetPassword && (
                            <Link
                                href="/forgot-password"
                                className="text-xs font-medium text-indigo-600 hover:text-indigo-500"
                            >
                                Forgot password?
                            </Link>
                        )}
                    </div>
                    <Input
                        id="password"
                        type="password"
                        name="password"
                        autoComplete="current-password"
                        required
                        value={data.password}
                        hasError={Boolean(errors.password)}
                        onChange={(event) => setData('password', event.target.value)}
                        className="mt-1"
                    />
                    <InputError message={errors.password} />
                </div>

                <label className="flex items-center gap-2 text-sm text-slate-600">
                    <input
                        type="checkbox"
                        checked={data.remember}
                        onChange={(event) => setData('remember', event.target.checked)}
                        className="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                    />
                    Remember this device
                </label>

                <Button type="submit" disabled={processing} className="w-full">
                    {processing ? 'Signing in...' : 'Sign in'}
                </Button>
            </form>
        </AuthLayout>
    );
}
