import { Area, Brackets, Button, Field } from '@/components/ui';
import SiteLayout from '@/layouts/site';
import { day, useShared } from '@/lib/shared';
import { router, useForm } from '@inertiajs/react';
import { Check, Download } from 'lucide-react';
import { useState } from 'react';

type Ask = { token: string; reference: string; kind: string; known: boolean; status: string; outcome: string | null; due: string; until: string | null };

export default function PrivacyRequest({ ask, kinds }: { ask: Ask | null; kinds: Record<string, string> }) {
    return (
        <SiteLayout quiet>
            <section className="on-dark bg-navy px-4 py-12 sm:px-6 sm:py-16"><div className="mx-auto max-w-xl"><Brackets><div className="light bg-white p-6 text-ink sm:p-9">{ask ? <Status a={ask} /> : <Form kinds={kinds} />}</div></Brackets></div></section>
        </SiteLayout>
    );
}

function Form({ kinds }: { kinds: Record<string, string> }) {
    const [sent, setSent] = useState(false);
    const f = useForm({ name: '', email: '', kind: 'see', details: '', website: '' });
    if (sent) return <div role="status"><Check size={36} className="mb-3 text-green" aria-hidden /><h1 className="text-3xl">Check your inbox</h1><p className="mt-3 text-lg">We sent a link to {f.data.email}. Open it to show us it is really you. We start after that.</p><p className="mt-4 text-muted">Nothing came? Look in your junk folder.</p><button type="button" className="link mt-2 min-h-11" onClick={() => setSent(false)}>Check the address</button></div>;
    return <><h1 className="text-3xl">Ask about your information</h1><p className="mt-3 mb-6 text-lg">It is free. We answer within 30 days.</p><form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post('/privacy-request', { preserveScroll: true, preserveState: true, onSuccess: () => setSent(true) }); }}>
        <fieldset><legend className="mb-2 font-semibold">What do you want?</legend><div className="space-y-2">{Object.entries(kinds).map(([k, l]) => <label key={k} className="flex min-h-12 items-center gap-3 rounded-ctl border-[1.5px] border-field px-4 py-2 has-checked:border-navy has-checked:bg-blue-wash"><input type="radio" name="kind" className="size-5 accent-navy" checked={f.data.kind === k} onChange={() => f.setData('kind', k)} />{l}</label>)}</div>{f.errors.kind && <p className="mt-1 text-sm font-medium text-red">{f.errors.kind}</p>}</fieldset>
        <Field label="Your name" required autoComplete="name" value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} error={f.errors.name} />
        <Field label="Email" type="email" required autoComplete="email" help="Use the address you gave us before." value={f.data.email} onChange={(e) => f.setData('email', e.target.value)} error={f.errors.email} />
        <Area label="Details" optional={f.data.kind !== 'correct'} help={f.data.kind === 'correct' ? 'Say what is wrong and what it should be.' : undefined} rows={3} maxLength={2000} value={f.data.details} onChange={(e) => f.setData('details', e.target.value)} error={f.errors.details} />
        <div className="absolute -left-[9999px]" aria-hidden><label>Leave this empty<input tabIndex={-1} autoComplete="off" value={f.data.website} onChange={(e) => f.setData('website', e.target.value)} /></label></div>
        <Button type="submit" busy={f.processing} className="w-full">Send my request</Button>
    </form></>;
}

function Status({ a }: { a: Ask }) {
    const { brand } = useShared();
    const [busy, setBusy] = useState(false);
    if (a.status === 'open' && !a.known) return <><h1 className="text-3xl">Is this you?</h1><p className="mt-3 mb-6 text-lg">You asked us: {a.kind.toLowerCase()}. Press the button and we start.</p><Button busy={busy} className="w-full" onClick={() => router.post(`/privacy-request/${a.token}`, {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Yes, it is me</Button><p className="mt-4 text-muted">If it was not you, close this page. Nothing happens.</p></>;
    if (a.status === 'open') return <div role="status"><h1 className="text-3xl">We are working on it</h1><p className="mt-3 text-lg">{a.kind}. You get our answer by {day(a.due)}.</p><p className="mt-4 text-muted">Your reference is {a.reference}. We write to you when it is done.</p></div>;
    return <div role="status"><h1 className="text-3xl">{a.status === 'done' ? 'It is done' : 'We could not do this'}</h1><p className="mt-3 text-lg whitespace-pre-line">{a.outcome}</p>{a.until && <div className="mt-6 space-y-3"><a className="btn btn-main w-full" href={`/privacy-request/${a.token}/copy.pdf`}><Download size={18} aria-hidden />Download to read</a><a className="btn btn-line w-full" href={`/privacy-request/${a.token}/copy.json`}>Download for another system</a><p className="text-muted">You can do this until {day(a.until)}.</p></div>}<p className="mt-6 text-muted">Your reference is {a.reference}. Not happy with the answer? Write to <a className="link" href={`mailto:${brand.email}`}>{brand.email}</a>, or complain to the Information Regulator.</p></div>;
}
