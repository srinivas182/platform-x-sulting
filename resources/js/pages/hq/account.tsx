import { Button, Field, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { router, useForm } from '@inertiajs/react';

export default function Account() {
    const f = useForm({ current_password: '', password: '', password_confirmation: '' });
    const bag = f.errors as Record<string, string | undefined>;
    return (
        <HqLayout title="My account" lead="Keep your own sign-in safe.">
            <div className="grid items-start gap-6 lg:grid-cols-2">
                <form className="panel space-y-5 p-5 sm:p-6" onSubmit={(e) => { e.preventDefault(); f.put('/user/password', { errorBag: 'updatePassword', preserveScroll: true, onSuccess: () => f.reset(), onError: () => f.reset('current_password') }); }}>
                    <h2 className="text-lg">Change my password</h2>
                    {f.recentlySuccessful && <p role="status" className="rounded-ctl bg-green-wash px-4 py-3 font-medium text-green">Your new password is saved.</p>}
                    <Field label="Current password" type="password" autoComplete="current-password" required value={f.data.current_password} onChange={(e) => f.setData('current_password', e.target.value)} error={bag.current_password} />
                    <Field label="New password" help="At least 12 characters." type="password" autoComplete="new-password" required value={f.data.password} onChange={(e) => f.setData('password', e.target.value)} error={bag.password} />
                    <Field label="New password again" type="password" autoComplete="new-password" required value={f.data.password_confirmation} onChange={(e) => f.setData('password_confirmation', e.target.value)} />
                    <Button type="submit" busy={f.processing}>Save my new password</Button>
                </form>
                <section className="panel p-5 sm:p-6">
                    <div className="flex items-center justify-between gap-4"><h2 className="text-lg">Two-step sign-in</h2><Tag tone="good">On</Tag></div>
                    <p className="mt-3">You need your phone and your password to sign in. This is always on for staff.</p>
                    <p className="mt-4 mb-4">Lost or used your recovery codes? Get a new set. The old ones stop working.</p>
                    <Button kind="line" onClick={() => router.post('/two-step/codes')}>Get new recovery codes</Button>
                </section>
            </div>
        </HqLayout>
    );
}
