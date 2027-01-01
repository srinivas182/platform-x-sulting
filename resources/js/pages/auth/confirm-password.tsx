import { Button, Field } from '@/components/ui';
import AuthLayout from '@/layouts/auth';
import { useForm } from '@inertiajs/react';

export default function ConfirmPassword() {
    const f = useForm({ password: '' });
    return (
        <AuthLayout title="Is it still you?" lead="Enter your password again before you change something sensitive.">
            <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post('/user/confirm-password', { onError: () => f.reset() }); }}>
                <Field label="Password" type="password" autoComplete="current-password" required autoFocus value={f.data.password} onChange={(e) => f.setData('password', e.target.value)} error={f.errors.password} />
                <Button type="submit" busy={f.processing} className="w-full">Continue</Button>
            </form>
        </AuthLayout>
    );
}
