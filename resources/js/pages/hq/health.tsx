import { Brackets, Button, Dialog, Field } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { dayTime } from '@/lib/shared';
import { Link, router, useForm } from '@inertiajs/react';
import { CircleAlert, CircleCheck, Download, TriangleAlert } from 'lucide-react';
import { useState } from 'react';

type C = { id: string; label: string; state: string; text: string; fix: string | null; href: string | null };
type Props = { checks: C[]; failed: { id: string; name: string; when: string }[]; troubles: { kind: string; what: string; times: number; last: string }[]; copy: { when: string; mb: number } | null };
const utc = (t: string) => dayTime(/[zZ]|[+-]\d\d:?\d\d$/.test(t) ? t : `${t.replace(' ', 'T')}Z`);

export default function Health({ checks, failed, troubles, copy }: Props) {
    const [ask, setAsk] = useState(false);
    const bad = checks.filter((c) => c.state === 'bad').length;
    const look = checks.filter((c) => c.state !== 'good');
    const good = checks.filter((c) => c.state === 'good');
    return (
        <HqLayout title="Health" lead="Is everything working? Administrators also get an email when something stops.">
            <Brackets><section className="bg-white p-5 sm:p-7"><p className="flex items-center gap-3 font-display text-2xl font-semibold text-navy sm:text-3xl">{bad ? <CircleAlert size={32} className="shrink-0 text-red" aria-hidden /> : look.length ? <TriangleAlert size={32} className="shrink-0 text-gold-deep" aria-hidden /> : <CircleCheck size={32} className="shrink-0 text-green" aria-hidden />}{bad ? `${bad} ${bad === 1 ? 'thing does' : 'things do'} not work` : look.length ? `${look.length} ${look.length === 1 ? 'thing needs' : 'things need'} a look` : 'Everything works'}</p>
                {look.length > 0 && <ul className="mt-5 divide-y divide-line border-t border-line">{look.map((c) => <li key={c.id} className="flex gap-3 py-4">{c.state === 'bad' ? <CircleAlert size={22} className="mt-0.5 shrink-0 text-red" aria-label="Does not work" /> : <TriangleAlert size={22} className="mt-0.5 shrink-0 text-gold-deep" aria-label="Needs a look" />}<div><h2 className="text-lg">{c.label}</h2><p>{c.text}</p>{c.fix && <p className="text-muted">{c.fix}</p>}{c.href && <Link className="link inline-flex min-h-11 items-center" href={c.href}>Open it<span className="sr-only">: {c.label}</span></Link>}</div></li>)}</ul>}</section></Brackets>
            {failed.length > 0 && <section className="panel mt-6 p-5 sm:p-6"><h2 className="text-xl">Work that did not finish</h2><ul className="mt-2 divide-y divide-line">{failed.map((j) => <li key={j.id} className="flex flex-wrap items-center gap-3 py-3"><span className="min-w-0 flex-1 basis-56"><b>{j.name}</b><span className="block text-sm text-muted">{utc(j.when)}</span></span><Button small kind="line" onClick={() => router.post(`/hq/health/failed/${j.id}`, {}, { preserveScroll: true })}>Try again</Button><Button small kind="line" onClick={() => router.delete(`/hq/health/failed/${j.id}`, { preserveScroll: true })}>Remove</Button></li>)}</ul></section>}
            {good.length > 0 && <section className="panel mt-6 p-5 sm:p-6"><h2 className="text-xl">Working</h2><ul className="mt-3 grid gap-x-8 gap-y-4 sm:grid-cols-2">{good.map((c) => <li key={c.id} className="flex gap-3"><CircleCheck size={20} className="mt-0.5 shrink-0 text-green" aria-hidden /><span><b>{c.label}</b><span className="block text-sm text-muted">{c.text}</span></span></li>)}</ul></section>}
            {troubles.length > 0 && <section className="panel mt-6 p-5 sm:p-6"><h2 className="text-xl">For your technical person</h2><p className="text-muted">Errors and slow pages from the last 7 days. No names or typed text are kept here.</p><ul className="mt-2 divide-y divide-line">{troubles.map((t) => <li key={t.kind + t.what} className="flex flex-wrap justify-between gap-x-6 py-2.5"><span className="min-w-0 break-all">{t.kind === 'slow' ? 'Slow: ' : ''}{t.what}</span><span className="text-sm text-muted">{t.times} {Number(t.times) === 1 ? 'time' : 'times'}, last {utc(t.last)}</span></li>)}</ul></section>}
            <section className="panel mt-6 flex flex-wrap items-center justify-between gap-5 p-5 sm:p-6"><div className="max-w-2xl"><h2 className="text-xl">Take your data with you</h2><p className="mt-1 text-muted">One zip with your content, customers, work, money and files, in formats other systems can read. Passwords, keys and bank account numbers stay out. We delete the copy after two days.</p>{copy && <p className="mt-2">Made on {dayTime(copy.when)}, {copy.mb} MB.</p>}</div><div className="flex flex-wrap gap-3">{copy && <a className="btn btn-line" href="/hq/health/export"><Download size={18} aria-hidden />Download</a>}<Button kind="line" onClick={() => setAsk(true)}>{copy ? 'Make a new copy' : 'Make a copy'}</Button></div></section>
            <Dialog open={ask} onClose={() => setAsk(false)} title="Make a copy of all data"><Copy done={() => setAsk(false)} /></Dialog>
        </HqLayout>
    );
}

function Copy({ done }: { done: () => void }) {
    const f = useForm({ password: '' });
    return <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post('/hq/health/export', { preserveScroll: true, onSuccess: done, onError: () => f.reset('password') }); }}><p>The file holds personal information. Keep it in a safe place and delete it when you are done.</p><Field label="Your password" type="password" autoComplete="current-password" value={f.data.password} onChange={(e) => f.setData('password', e.target.value)} error={f.errors.password} /><Button type="submit" busy={f.processing} className="w-full">Make the copy</Button></form>;
}
