import { Button, ButtonLink, Field, Tick } from '@/components/ui';
import AuthLayout from '@/layouts/auth';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

export default function TwoStepSetup({ qr, secret, codes }: { qr?: string; secret?: string; codes?: string[] }) {
    const f = useForm({ code: '' });
    const [saved, setSaved] = useState(false);
    const [copied, setCopied] = useState(false);

    if (codes) {
        const text = codes.join('\n');
        return (
            <AuthLayout title="Keep these recovery codes safe" lead="If you lose your phone, one of these codes lets you in. Each one works once.">
                <ul className="grid gap-x-6 gap-y-2 rounded-ctl bg-wash p-5 text-[15px] sm:grid-cols-2">{codes.map((c) => <li key={c} className="break-all">{c}</li>)}</ul>
                <div className="mt-4 flex flex-wrap gap-3">
                    <Button kind="line" small onClick={() => navigator.clipboard.writeText(text).then(() => setCopied(true))}>{copied ? 'Copied' : 'Copy codes'}</Button>
                    <a className="btn btn-line btn-sm" download="recovery-codes.txt" href={`data:text/plain;charset=utf-8,${encodeURIComponent(text)}`}>Download</a>
                </div>
                <div className="my-4"><Tick checked={saved} onChange={(e) => setSaved(e.target.checked)}>I have saved these codes somewhere safe</Tick></div>
                {saved ? <ButtonLink href="/home" className="w-full">Open my workspace</ButtonLink> : <Button disabled className="w-full">Open my workspace</Button>}
            </AuthLayout>
        );
    }
    return (
        <AuthLayout wide title="Protect your account with a second step" lead="A stolen password alone will never be enough to get in. This takes about a minute.">
            <div className="grid items-start gap-8 sm:grid-cols-[220px_1fr]">
                <div role="img" aria-label="QR code for your authenticator app" className="mx-auto w-[220px] rounded-ctl border border-line p-3 [&_svg]:h-auto [&_svg]:w-full" dangerouslySetInnerHTML={{ __html: qr ?? '' }} />
                <div>
                    <ol className="list-decimal space-y-2 pl-5">
                        <li>Open an authenticator app, such as Google Authenticator or Microsoft Authenticator.</li>
                        <li>Scan this code with it.</li>
                        <li>Type the 6 digits it shows.</li>
                    </ol>
                    <details className="mt-3"><summary className="link">I cannot scan it</summary><p className="mt-2 text-sm">Add an account by hand and enter this key:</p><code className="mt-1 block rounded bg-wash px-3 py-2 text-sm break-all">{secret}</code></details>
                    <form className="mt-6 space-y-4" onSubmit={(e) => { e.preventDefault(); f.post('/two-step', { onError: () => f.reset() }); }}>
                        <Field label="6-digit code" required inputMode="numeric" autoComplete="one-time-code" maxLength={6} className="font-display text-xl tracking-[.3em]" value={f.data.code} onChange={(e) => f.setData('code', e.target.value.replace(/\D/g, ''))} error={f.errors.code} />
                        <Button type="submit" busy={f.processing} className="w-full">Turn on two-step sign-in</Button>
                    </form>
                </div>
            </div>
        </AuthLayout>
    );
}
