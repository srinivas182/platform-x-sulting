import { Button, ButtonLink, Field } from '@/components/ui';
import AuthLayout from '@/layouts/auth';
import { useShared } from '@/lib/shared';
import { useForm } from '@inertiajs/react';

type Props = { token: string; invitation: { name: string; email: string; roles: string[] } | null };

export default function AcceptInvitation({ token, invitation }: Props) {
    const { brand } = useShared();
    const f = useForm({ name: invitation?.name ?? '', password: '', password_confirmation: '' });
    if (!invitation) {
        return (
            <AuthLayout title="This link no longer works" lead="It may have been used, replaced or be more than 7 days old. Ask the person who invited you to send a new one.">
                <ButtonLink href="/login" kind="line" className="w-full">Go to sign in</ButtonLink>
            </AuthLayout>
        );
    }
    return (
        <AuthLayout title={`Welcome to ${brand.name}, ${invitation.name.split(' ')[0]}`} lead={`Your role: ${invitation.roles.join(', ')}. You will sign in with ${invitation.email}.`}>
            <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post(`/invitation/${token}`); }}>
                <Field label="Your name" autoComplete="name" required value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} error={f.errors.name} />
                <Field label="Choose a password" help="At least 12 characters. Three or four unrelated words work well." type="password" autoComplete="new-password" required value={f.data.password} onChange={(e) => f.setData('password', e.target.value)} error={f.errors.password} />
                <Field label="Password again" type="password" autoComplete="new-password" required value={f.data.password_confirmation} onChange={(e) => f.setData('password_confirmation', e.target.value)} />
                <Button type="submit" busy={f.processing} className="w-full">Create my account</Button>
            </form>
        </AuthLayout>
    );
}
