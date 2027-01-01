import { Area, Brackets, Button, Field, Tick } from '@/components/ui';
import SiteLayout from '@/layouts/site';
import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

export default function Apply() {
    const [sent, setSent] = useState(false);
    const f = useForm({ name: '', email: '', phone: '', area: '', about: '', agree: false, website: '' });
    const t = (k: 'name' | 'email' | 'phone' | 'area') => ({ value: f.data[k], onChange: (e: { target: { value: string } }) => f.setData(k, e.target.value), error: f.errors[k] });
    return (
        <SiteLayout>
            <section className="on-dark bg-navy py-12 sm:py-20"><div className="mx-auto grid max-w-6xl px-4 sm:px-6 items-start gap-10 lg:grid-cols-[1fr_500px]">
                <div className="text-white"><h1 className="text-4xl leading-tight text-white sm:text-5xl">Bring us business owners who need help</h1><p className="mt-4 max-w-[52ch] text-lg text-[#c9d4e6]">You open the door and stay with the client. Our specialists do the work. You earn when the client has paid.</p>
                    <ol className="mt-8 space-y-4">{[['Apply here', 'A person reads it and phones you.'], ['Checks and a contract', 'We confirm who you are and agree the rules in writing.'], ['Five short lessons', 'How we work, what we never promise, and how you earn.'], ['Your own page', 'Your leads, your next steps and your earnings, on your phone.']].map(([h, x], n) => <li key={h} className="flex gap-4"><span className="grid size-9 shrink-0 place-items-center rounded-full bg-navy-3 font-semibold">{n + 1}</span><div><b className="text-lg">{h}</b><p className="text-[#c9d4e6]">{x}</p></div></li>)}</ol>
                    <p className="mt-8 max-w-[52ch] text-[#c9d4e6]">There is no fee to join, and nobody earns from bringing in other agents.</p></div>
                <Brackets><div className="light relative bg-white p-6 text-ink sm:p-8">{sent ? <div role="status"><h2 className="text-2xl">Thank you</h2><p className="mt-2">A person reads every application. If it fits, we phone you.</p><p className="mt-4"><Link className="link" href="/services">See how we help</Link></p></div> : <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); f.post('/agents/apply', { preserveScroll: true, onSuccess: () => setSent(true) }); }}><h2 className="text-2xl">Apply</h2><Field label="Your name" required autoComplete="name" maxLength={120} {...t('name')} /><div className="grid gap-4 sm:grid-cols-2"><Field label="Email" type="email" required autoComplete="email" {...t('email')} /><Field label="Phone" type="tel" required autoComplete="tel" {...t('phone')} /></div><Field label="Where do you work?" help="Town, province or sector." required maxLength={120} {...t('area')} /><Area label="Which business owners do you know, and how?" rows={4} required maxLength={3000} value={f.data.about} onChange={(e) => f.setData('about', e.target.value)} error={f.errors.about} /><div className="absolute -left-[9999px]" aria-hidden><label>Leave this empty<input tabIndex={-1} autoComplete="off" value={f.data.website} onChange={(e) => f.setData('website', e.target.value)} /></label></div><Tick checked={f.data.agree} onChange={(e) => f.setData('agree', e.target.checked)} error={f.errors.agree}>You may keep my details to handle this application</Tick><Button type="submit" busy={f.processing} className="w-full">Send my application</Button></form>}</div></Brackets>
            </div></section>
        </SiteLayout>
    );
}
