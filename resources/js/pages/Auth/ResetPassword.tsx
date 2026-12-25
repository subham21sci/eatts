import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/Button';
import { Input } from '@/components/Input';
import { InputError } from '@/components/InputError';
import { Label } from '@/components/Label';
import { AuthLayout } from '@/layouts/AuthLayout';

interface ResetPasswordProps {
    email: string;
    token: string;
}

export default function ResetPassword({ email, token }: ResetPasswordProps) {
    const { data, setData, post, processing, errors, reset } = useForm({
        token,
        email,
        password: '',
        password_confirmation: '',
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/reset-password', {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <AuthLayout
            title="Set a new password"
            subtitle="Choose a strong password for your account."
        >
            <form onSubmit={handleSubmit} className="space-y-4">
                <div>
                    <Label htmlFor="email">Email address</Label>
                    <Input
                        id="email"
                        type="email"
                        name="email"
                        required
                        value={data.email}
                        hasError={Boolean(errors.email)}
                        onChange={(event) => setData('email', event.target.value)}
                        className="mt-1"
                    />
                    <InputError message={errors.email} />
                </div>

                <div>
                    <Label htmlFor="password">New password</Label>
                    <Input
                        id="password"
                        type="password"
                        name="password"
                        autoComplete="new-password"
                        autoFocus
                        required
                        value={data.password}
                        hasError={Boolean(errors.password)}
                        onChange={(event) => setData('password', event.target.value)}
                        className="mt-1"
                    />
                    <InputError message={errors.password} />
                </div>

                <div>
                    <Label htmlFor="password_confirmation">Confirm password</Label>
                    <Input
                        id="password_confirmation"
                        type="password"
                        name="password_confirmation"
                        autoComplete="new-password"
                        required
                        value={data.password_confirmation}
                        hasError={Boolean(errors.password_confirmation)}
                        onChange={(event) =>
                            setData('password_confirmation', event.target.value)
                        }
                        className="mt-1"
                    />
                    <InputError message={errors.password_confirmation} />
                </div>

                <Button type="submit" disabled={processing} className="w-full">
                    {processing ? 'Updating...' : 'Reset password'}
                </Button>
            </form>
        </AuthLayout>
    );
}
