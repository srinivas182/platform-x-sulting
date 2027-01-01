import { Brackets, Button, Field } from '@/components/ui';
import SiteLayout from '@/layouts/site';
import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

export default function Join() {
    const [sent, setSent] = useState(false);
    const f = useForm({ email: '', website: '' });
    return (
        <SiteLayout quiet>
            <section className="on-dark bg-navy px-4 py-12 sm:px-6 sm:py-20"><div className="mx-auto max-w-xl"><Brackets><div className="light relative bg-white p-6 text-ink sm:p-9">
                <h1 className="text-3xl">Get your sharing page</h1>
                {sent ? <div role="status"><p className="mt-3 text-lg">If we know this address, your private link is on its way. It works for 7 days.</p><p className="mt-4">Nothing after ten minutes? Look in your spam folder, or try the address you used with us before.</p></div> : <form className="mt-3 space-y-5" onSubmit={(e) => { e.preventDefault(); f.post('/refer/join', { preserveScroll: true, onSuccess: () => setSent(true) }); }}><p className="text-lg">Use the email address you gave us before. We send a private link there.</p><Field label="Email" type="email" required autoComplete="email" value={f.data.email} onChange={(e) => f.setData('email', e.target.value)} error={f.errors.email} /><div className="absolute -left-[9999px]" aria-hidden><label>Leave this empty<input tabIndex={-1} autoComplete="off" value={f.data.website} onChange={(e) => f.setData('website', e.target.value)} /></label></div><Button type="submit" busy={f.processing} className="w-full">Send my link</Button></form>}
                <p className="mt-6 border-t border-line pt-4">New here? <Link className="link" href="/checks">Take a free check first</Link>. Already have your page? <Link className="link" href="/login">Sign in</Link></p>
            </div></Brackets></div></section>
        </SiteLayout>
    );
}
