import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/Button';
import { Input } from '@/components/Input';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AuthLayout } from '@/layouts/AuthLayout';

interface ForgotPasswordProps {
    status: string | null;
}

export default function ForgotPassword({ status }: ForgotPasswordProps) {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/forgot-password');
    };

    return (
        <AuthLayout
            title="Reset password"
            subtitle="Enter your work email and we will send a password reset link."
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
                        autoFocus
                        required
                        value={data.email}
                        hasError={Boolean(errors.email)}
                        onChange={(event) => setData('email', event.target.value)}
                        className="mt-1"
                    />
                    <InputError message={errors.email} />
                </div>

                <Button type="submit" disabled={processing} className="w-full">
                    {processing ? 'Sending link...' : 'Send reset link'}
                </Button>

                <p className="text-center text-sm text-slate-500">
                    <Link
                        href="/login"
                        className="font-medium text-indigo-600 hover:text-indigo-500"
                    >
                        Back to sign in
                    </Link>
                </p>
            </form>
        </AuthLayout>
    );
}
