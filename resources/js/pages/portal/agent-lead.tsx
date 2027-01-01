import { dueText, inDays } from '@/components/crm';
import { Area, Brackets, Button, cx, Dialog, Field, Tag } from '@/components/ui';
import PortalLayout from '@/layouts/portal';
import { dayTime, rand } from '@/lib/shared';
import { Link, router, useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';
import type { AgentLead } from './agent';

type Props = { lead: AgentLead & { email: string | null; phone: string | null; with: string | null; reference: string; lost: string | null }; tasks: { id: number; body: string; due: string | null }[]; story: { id: number; title: string; body: string; who: string; when: string }[]; proposals: { id: number; title: string; status: string; value: number }[]; moves: Record<string, string> | null; kinds: Record<string, string> };

export default function AgentLeadPage({ lead: l, tasks, story, proposals, moves, kinds }: Props) {
    const [ask, setAsk] = useState(false);
    const keys = Object.keys(moves ?? {});
    const at = keys.indexOf(l.stage);
    return (
        <PortalLayout title={l.name} lead={<><Link className="underline underline-offset-2" href="/portal/agent">My leads</Link>. {[l.company, l.service, l.reference].filter(Boolean).join(', ')}</>}>
            {moves ? <ol aria-label="Stage" className="mb-6 flex overflow-x-auto rounded-ctl border border-line bg-white">{keys.map((k, i) => <li key={k} className="flex-1"><button type="button" aria-current={i === at ? 'step' : undefined} onClick={() => i !== at && router.put(`/portal/agent/leads/${l.id}/stage`, { stage: k }, { preserveScroll: true })} className={cx('flex min-h-12 w-full items-center justify-center gap-1.5 border-r border-line px-1 text-sm font-medium whitespace-nowrap sm:px-3 sm:text-base', i === at ? 'bg-navy text-white' : i < at ? 'bg-green-wash text-green' : 'hover:bg-wash')}>{i < at && <Check size={16} className="max-sm:hidden" aria-hidden />}{moves[k]}</button></li>)}</ol> : <p className="mb-6 rounded-ctl bg-blue-wash p-4">{l.stage === 'won' ? 'They are a client now. Well done. What they pay shows on your earnings page.' : l.stage === 'lost' ? `Closed. ${l.lost ?? ''}` : 'Our team leads this step. Stay in touch with the client and keep your notes here.'}</p>}
            <div className="grid items-start gap-6 lg:grid-cols-[1fr_310px]">
                <div className="min-w-0 space-y-6">
                    {l.open && <Brackets><section className="bg-white p-5 sm:p-6"><h2 className="text-xl">{tasks.length ? 'Next step' : 'What happens next?'}</h2>{tasks.length > 0 && <ul className="mt-1 divide-y divide-line">{tasks.map((t) => { const late = !!t.due && t.due < inDays(0); return <li key={t.id} className="flex flex-wrap items-center gap-x-5 gap-y-2 py-3"><div className="min-w-0 flex-1 basis-52"><p className="text-lg">{t.body}</p><p className={cx('text-sm', late ? 'font-medium text-red' : 'text-muted')}>{dueText(t.due, late)}</p></div><Button small kind="line" onClick={() => router.put(`/portal/agent/leads/${l.id}/tasks/${t.id}`, {}, { preserveScroll: true })}>Done<span className="sr-only">: {t.body}</span></Button></li>; })}</ul>}<Log id={l.id} kinds={kinds} /></section></Brackets>}
                    <section className="panel p-5 sm:p-6"><h2 className="mb-3 text-xl">So far</h2>{story.length ? <ul className="divide-y divide-line">{story.map((s) => <li key={s.id} className="py-3"><p className="break-words whitespace-pre-line"><b>{s.title}.</b> {s.body}</p><p className="text-sm text-muted">{s.who}, {dayTime(s.when)}</p></li>)}</ul> : <p className="text-muted">Nothing yet.</p>}</section>
                </div>
                <div className="space-y-6">
                    <section className="panel p-5 sm:p-6"><h2 className="text-lg">Reach them</h2><ul className="mt-2">{l.phone && <li className="flex flex-wrap gap-x-5"><a className="link inline-flex min-h-11 items-center" href={`tel:${l.phone.replace(/[^\d+]/g, '')}`}>{l.phone}</a><a className="link inline-flex min-h-11 items-center" target="_blank" rel="noopener" href={`https://wa.me/${l.phone.replace(/\D/g, '').replace(/^0/, '27')}`}>WhatsApp</a></li>}{l.email && <li><a className="link inline-flex min-h-11 items-center break-all" href={`mailto:${l.email}`}>{l.email}</a></li>}</ul>{l.with && <p className="mt-2 border-t border-line pt-3 text-sm text-muted">In our team: {l.with}</p>}</section>
                    <section className="panel p-5 sm:p-6"><h2 className="text-lg">Proposal</h2>{proposals.length > 0 && <ul className="mt-2 divide-y divide-line">{proposals.map((p) => <li key={p.id} className="py-2.5"><p>{p.title}</p><p className="mt-1 flex flex-wrap items-center gap-2 text-sm">{rand(p.value)}, excluding VAT <Tag tone="info">{p.status}</Tag></p></li>)}</ul>}{l.open && !proposals.length && <><p className="mt-2 text-muted">Ready when you know the problem, the budget and who decides.</p><Button small kind="line" className="mt-3 w-full" onClick={() => setAsk(true)}>Ask for a proposal</Button></>}</section>
                </div>
            </div>
            <Dialog open={ask} onClose={() => setAsk(false)} title="Ask for a proposal"><Ask id={l.id} done={() => setAsk(false)} /></Dialog>
        </PortalLayout>
    );
}

function Log({ id, kinds }: { id: number; kinds: Record<string, string> }) {
    const f = useForm({ kind: 'call', body: '', next: '', next_on: inDays(2) });
    return <form className="mt-4 border-t border-line pt-4" onSubmit={(e) => { e.preventDefault(); f.transform((d) => ({ ...d, next_on: d.next ? d.next_on : null })); f.post(`/portal/agent/leads/${id}/log`, { preserveScroll: true, onSuccess: () => f.reset() }); }}>
        <div role="group" aria-label="Kind" className="flex flex-wrap gap-2">{Object.entries(kinds).map(([k, n]) => <button key={k} type="button" aria-pressed={f.data.kind === k} onClick={() => f.setData('kind', k)} className={cx('min-h-11 rounded-ctl border-[1.5px] px-3.5 font-medium', f.data.kind === k ? 'border-navy bg-navy text-white' : 'border-field hover:border-navy')}>{n}</button>)}</div>
        <div className="mt-4 space-y-4"><Area label="What was said?" rows={2} maxLength={3000} value={f.data.body} onChange={(e) => f.setData('body', e.target.value)} error={f.errors.body} /><div className="grid gap-4 sm:grid-cols-[1fr_170px]"><Field label="Next step" optional maxLength={300} value={f.data.next} onChange={(e) => f.setData('next', e.target.value)} error={f.errors.next} /><Field label="By" type="date" value={f.data.next_on} onChange={(e) => f.setData('next_on', e.target.value)} error={f.errors.next_on} /></div><Button type="submit" busy={f.processing} disabled={!f.data.body.trim()}>Save</Button></div>
    </form>;
}

function Ask({ id, done }: { id: number; done: () => void }) {
    const f = useForm({ body: '' });
    return <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); f.post(`/portal/agent/leads/${id}/proposal`, { preserveScroll: true, onSuccess: done }); }}><p>Our team writes it and checks the price. Please do not promise an amount.</p><Area autoFocus label="The problem, the budget and who decides" rows={4} maxLength={2000} value={f.data.body} onChange={(e) => f.setData('body', e.target.value)} error={f.errors.body} /><Button type="submit" busy={f.processing} className="w-full">Send to our team</Button></form>;
}
