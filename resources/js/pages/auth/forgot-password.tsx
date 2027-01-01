import { Button, Field } from '@/components/ui';
import AuthLayout from '@/layouts/auth';
import { Link, useForm } from '@inertiajs/react';

export default function ForgotPassword() {
    const f = useForm({ email: '' });
    return (
        <AuthLayout title="Choose a new password" lead="Enter your work email. If it has an account, we will send a link.">
            {f.wasSuccessful ? (
                <p role="status" className="rounded-ctl bg-green-wash px-4 py-3 font-medium text-green">Check your inbox. The link works for 60 minutes.</p>
            ) : (
                <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post('/forgot-password'); }}>
                    <Field label="Email" type="email" autoComplete="username" required autoFocus value={f.data.email} onChange={(e) => f.setData('email', e.target.value)} error={f.errors.email} />
                    <Button type="submit" busy={f.processing} className="w-full">Send the link</Button>
                </form>
            )}
            <p className="mt-5 text-center"><Link href="/login" className="link">Back to sign in</Link></p>
        </AuthLayout>
    );
}
