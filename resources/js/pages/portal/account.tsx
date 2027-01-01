import { Button, ButtonLink, Field, Tag } from '@/components/ui';
import PortalLayout from '@/layouts/portal';
import { useShared } from '@/lib/shared';
import { router, useForm } from '@inertiajs/react';

export default function Account() {
    const { me } = useShared();
    const f = useForm({ current_password: '', password: '', password_confirmation: '' });
    const bag = f.errors as Record<string, string | undefined>;
    return (
        <PortalLayout title="My account" lead={me?.email}>
            <div className="grid items-start gap-6 lg:grid-cols-2">
                <section className="panel p-5 sm:p-6"><div className="flex items-center justify-between gap-4"><h2 className="text-lg">Two-step sign-in</h2>{me?.twoStep ? <Tag tone="good">On</Tag> : <Tag tone="warn">Off</Tag>}</div>{me?.twoStep ? <><p className="my-4">You need your phone and your password to sign in.</p><Button kind="line" onClick={() => router.post('/two-step/codes')}>Get new recovery codes</Button></> : <><p className="my-4">Your business numbers are here. Add a code from your phone, so a stolen password alone is not enough.</p><ButtonLink href="/two-step">Turn it on</ButtonLink></>}</section>
                <form className="panel space-y-5 p-5 sm:p-6" onSubmit={(e) => { e.preventDefault(); f.put('/user/password', { errorBag: 'updatePassword', preserveScroll: true, onSuccess: () => f.reset(), onError: () => f.reset('current_password') }); }}>
                    <h2 className="text-lg">Change my password</h2>
                    {f.recentlySuccessful && <p role="status" className="rounded-ctl bg-green-wash px-4 py-3 font-medium text-green">Your new password is saved.</p>}
                    <Field label="Current password" type="password" autoComplete="current-password" required value={f.data.current_password} onChange={(e) => f.setData('current_password', e.target.value)} error={bag.current_password} />
                    <Field label="New password" help="At least 12 characters." type="password" autoComplete="new-password" required value={f.data.password} onChange={(e) => f.setData('password', e.target.value)} error={bag.password} />
                    <Field label="New password again" type="password" autoComplete="new-password" required value={f.data.password_confirmation} onChange={(e) => f.setData('password_confirmation', e.target.value)} />
                    <Button type="submit" kind={me?.twoStep ? 'main' : 'line'} busy={f.processing}>Save my new password</Button>
                </form>
            </div>
        </PortalLayout>
    );
}
