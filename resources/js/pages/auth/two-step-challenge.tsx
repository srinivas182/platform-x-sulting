import { Button, Field } from '@/components/ui';
import AuthLayout from '@/layouts/auth';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

export default function TwoStepChallenge() {
    const [recovery, setRecovery] = useState(false);
    const f = useForm({ code: '', recovery_code: '' });
    return (
        <AuthLayout title={recovery ? 'Use a recovery code' : 'Enter your 6-digit code'} lead={recovery ? 'Each recovery code works once.' : 'Open your authenticator app to see it.'}>
            <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post('/two-factor-challenge', { onError: () => f.reset() }); }}>
                {recovery ? (
                    <Field key="r" label="Recovery code" autoFocus required autoComplete="one-time-code" value={f.data.recovery_code} onChange={(e) => f.setData('recovery_code', e.target.value)} error={f.errors.recovery_code} />
                ) : (
                    <Field key="c" label="Code" autoFocus required inputMode="numeric" autoComplete="one-time-code" maxLength={6} className="text-center font-display text-2xl tracking-[.3em]" value={f.data.code} onChange={(e) => f.setData('code', e.target.value.replace(/\D/g, ''))} error={f.errors.code} />
                )}
                <Button type="submit" busy={f.processing} className="w-full">Sign in</Button>
                <p className="text-center"><button type="button" className="link" onClick={() => { setRecovery(!recovery); f.reset(); f.clearErrors(); }}>{recovery ? 'Use my authenticator app' : 'I do not have my phone'}</button></p>
            </form>
        </AuthLayout>
    );
}
