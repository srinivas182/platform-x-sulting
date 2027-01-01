import { Button, Field, Tick } from '@/components/ui';
import AuthLayout from '@/layouts/auth';
import { useShared } from '@/lib/shared';
import { Link, useForm } from '@inertiajs/react';

export default function Login() {
    const { status } = useShared();
    const f = useForm({ email: '', password: '', remember: false });
    return (
        <AuthLayout title="Sign in to your workspace">
            {status && <p className="mb-5 rounded-ctl bg-green-wash px-4 py-3 font-medium text-green" role="status">{status}</p>}
            <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post('/login', { onError: () => f.reset('password') }); }}>
                <Field label="Email" type="email" autoComplete="username" required autoFocus value={f.data.email} onChange={(e) => f.setData('email', e.target.value)} error={f.errors.email} />
                <Field label="Password" type="password" autoComplete="current-password" required value={f.data.password} onChange={(e) => f.setData('password', e.target.value)} error={f.errors.password} />
                <Tick checked={f.data.remember} onChange={(e) => f.setData('remember', e.target.checked)}>Keep me signed in on this device</Tick>
                <Button type="submit" busy={f.processing} className="w-full">Sign in</Button>
                <p className="text-center"><Link href="/forgot-password" className="link">I forgot my password</Link></p>
            </form>
        </AuthLayout>
    );
}
