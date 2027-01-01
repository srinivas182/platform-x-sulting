import { Button, Field } from '@/components/ui';
import AuthLayout from '@/layouts/auth';
import { useForm } from '@inertiajs/react';

export default function ResetPassword({ token, email }: { token: string; email: string }) {
    const f = useForm({ token, email, password: '', password_confirmation: '' });
    return (
        <AuthLayout title="Choose a new password">
            <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post('/reset-password'); }}>
                <Field label="Email" type="email" autoComplete="username" required value={f.data.email} onChange={(e) => f.setData('email', e.target.value)} error={f.errors.email} />
                <Field label="New password" help="At least 12 characters. Three or four unrelated words work well." type="password" autoComplete="new-password" required value={f.data.password} onChange={(e) => f.setData('password', e.target.value)} error={f.errors.password} />
                <Field label="New password again" type="password" autoComplete="new-password" required value={f.data.password_confirmation} onChange={(e) => f.setData('password_confirmation', e.target.value)} />
                <Button type="submit" busy={f.processing} className="w-full">Save my new password</Button>
            </form>
        </AuthLayout>
    );
}
