import { dueText, type Entry, inDays, type Lead, type Opt, Score, Timeline } from '@/components/crm';
import { Area, Brackets, Button, cx, Dialog, Field, Select, Tag, Tick } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, rand, useShared } from '@/lib/shared';
import { clock, longDay } from '@/lib/times';
import { Link, router, useForm } from '@inertiajs/react';
import { Check, Paperclip } from 'lucide-react';
import { useRef, useState } from 'react';
import { LoseLead } from './leads';

type Props = {
    lead: Lead & { serviceId: number | null; ownerId: number | null; agentId: number | null; agentHow: 'found' | 'given' | null; why: { label: string; points: number }[]; source: Record<string, string | null>; referral: { by: string; card: string | null; review: string } | null; lostReason: string | null; created: string; call: { when: string; mode: string } | null };
    tasks: { id: number; body: string; due: string | null }[];
    person: { id: number; name: string; email: string | null; phone: string | null; job: string | null; mayMarket: boolean };
    company: { id: number; name: string; size: string | null; sector: string | null; public: boolean } | null;
    papers: { href: string; title: string; line: string; state: string; total: number }[] | null;
    timeline: Entry[]; stages: Record<string, string>; kinds: Record<string, string>; owners: Opt[]; services: Opt[]; agents: Opt[];
};

export default function LeadPage({ lead: l, tasks, person: p, company: c, papers, timeline, stages, kinds, owners, services, agents }: Props) {
    const { me } = useShared();
    const edit = !!me?.can.includes('leads.edit');
    const open = !['won', 'lost'].includes(l.stage);
    const [lose, setLose] = useState(false);
    const names = Object.entries(stages).filter(([k]) => !['won', 'lost'].includes(k));
    const at = names.findIndex(([k]) => k === l.stage);
    const move = (stage: string) => router.put(`/hq/leads/${l.id}/stage`, { stage }, { preserveScroll: true });
    const from = l.referral ? `${l.referral.by} shared it${l.referral.card ? ` with the card “${l.referral.card}”` : ''}` : l.source.how ?? (l.source.campaign ? `The campaign “${l.source.campaign}”` : l.source.from ? `${l.source.from}` : 'Straight to the website');
    return (
        <HqLayout title={p.name} lead={<><Link href="/hq/leads" className="link">Leads</Link>. {c?.name ?? 'No company yet'}, {l.reference}</>} action={edit && open && <div className="flex gap-2"><Button kind="line" onClick={() => setLose(true)}>Lost</Button><Button kind="line" onClick={() => move('won')}>Won</Button></div>}>
            {open ? <ol aria-label="Stage" className="mb-6 flex overflow-x-auto rounded-ctl border border-line bg-white">{names.map(([k, n], i) => <li key={k} className="flex-1"><button type="button" disabled={!edit} aria-current={i === at ? 'step' : undefined} onClick={() => i !== at && move(k)} className={cx('flex min-h-12 w-full items-center justify-center gap-1.5 border-r border-line px-3 font-medium whitespace-nowrap', i === at ? 'bg-navy text-white' : i < at ? 'bg-green-wash text-green' : 'hover:bg-wash')}>{i < at && <Check size={16} aria-hidden />}{n}</button></li>)}</ol>
                : <div className={cx('mb-6 flex flex-wrap items-center justify-between gap-3 rounded-box p-5', l.stage === 'won' ? 'bg-green-wash' : 'bg-[#e9eef6]')}><p><b className="font-display text-lg">{l.stage === 'won' ? 'Won' : 'Lost'}</b>{l.lostReason && `. ${l.lostReason}`}</p>{edit && <Button small kind="line" onClick={() => move('contacted')}>Open it again</Button>}</div>}
            <div className="grid items-start gap-6 xl:grid-cols-[1fr_350px]">
                <div className="min-w-0 space-y-6">
                    {open && <Next l={l} tasks={tasks} edit={edit} />}
                    {edit && <Log id={l.id} kinds={kinds} />}
                    <section className="panel p-5 sm:p-6" aria-labelledby="story"><h2 id="story" className="mb-5 text-xl">Everything so far</h2><Timeline items={timeline} /></section>
                </div>
                <div className="space-y-6">
                    {papers && <section className="panel p-5 sm:p-6"><h2 className="text-lg">Proposals and invoices</h2>{papers.length > 0 && <ul className="mt-2 divide-y divide-line">{papers.map((x) => <li key={x.href} className="py-3"><Link href={x.href} className="link">{x.title}</Link><p className="text-sm text-muted">{x.line}, {rand(x.total)}. {x.state}</p></li>)}</ul>}{me?.can.includes('proposals.edit') && open && <Button kind="line" className="mt-3 w-full" onClick={() => router.post(`/hq/leads/${l.id}/proposals`)}>Write a proposal</Button>}{me?.can.includes('billing.edit') && <Extra id={l.id} />}</section>}
                    <section className="panel p-5 sm:p-6"><h2 className="text-lg"><Link href={`/hq/clients/people/${p.id}`} className="hover:underline">{p.name}</Link></h2>{p.job && <p className="text-muted">{p.job}</p>}
                        <ul className="mt-3 space-y-1">{p.phone && <li className="flex flex-wrap gap-x-4"><a className="link inline-flex min-h-8 items-center" href={`tel:${p.phone.replace(/[^\d+]/g, '')}`}>{p.phone}</a><a className="link inline-flex min-h-8 items-center" target="_blank" rel="noopener" href={`https://wa.me/${p.phone.replace(/\D/g, '').replace(/^0/, '27')}`}>WhatsApp</a></li>}{p.email && <li><a className="link inline-flex min-h-8 items-center break-all" href={`mailto:${p.email}`}>{p.email}</a></li>}</ul>
                        {c && <div className="mt-4 border-t border-line pt-4"><Link href={`/hq/clients/companies/${c.id}`} className="link">{c.name}</Link><p className="text-sm text-muted">{[c.sector ?? 'Sector not known', c.size ?? 'Size not known'].join(', ')}</p>{c.public && <p className="mt-2 rounded-ctl bg-gold-wash p-3 text-sm text-gold-deep">Public sector. Nobody can earn a referral reward on this work.</p>}</div>}
                        <p className="mt-4 border-t border-line pt-4 text-sm text-muted">{p.mayMarket ? 'May receive marketing.' : 'Has not agreed to marketing. Reply about this request only.'}</p></section>
                    <section className="panel p-5 sm:p-6"><div className="flex items-center justify-between"><h2 className="text-lg">Why this score</h2><Score score={l.score} h={l.heat} /></div><ul className="mt-3 divide-y divide-line">{l.why.map((w) => <li key={w.label} className={cx('flex justify-between gap-4 py-2', !w.points && 'text-muted')}><span>{w.label}</span><b>{w.points ? `+${w.points}` : '0'}</b></li>)}</ul></section>
                    <Details l={l} agents={agents} owners={owners} services={services} edit={edit} from={from} />
                </div>
            </div>
            <Dialog open={lose} onClose={() => setLose(false)} title={`Mark ${p.name} as lost?`}><LoseLead id={l.id} done={() => setLose(false)} /></Dialog>
        </HqLayout>
    );
}

function Next({ l, tasks, edit }: { l: Props['lead']; tasks: Props['tasks']; edit: boolean }) {
    const f = useForm({ body: '', due_on: inDays(1) });
    const [more, setMore] = useState(false);
    const form = <form className="mt-4 grid gap-4 sm:grid-cols-[1fr_170px_auto] sm:items-end" onSubmit={(e) => { e.preventDefault(); f.post(`/hq/leads/${l.id}/tasks`, { preserveScroll: true, onSuccess: () => { f.reset(); setMore(false); } }); }}><Field label="What happens next?" required maxLength={300} placeholder="Call to agree a start date" value={f.data.body} onChange={(e) => f.setData('body', e.target.value)} error={f.errors.body} /><Field label="By" type="date" required value={f.data.due_on} onChange={(e) => f.setData('due_on', e.target.value)} error={f.errors.due_on} /><Button type="submit" kind={tasks.length ? 'line' : 'main'} busy={f.processing}>Save</Button></form>;
    return (
        <Brackets><section className="bg-white p-5 sm:p-6" aria-labelledby="next"><h2 id="next" className="text-xl">{tasks.length || l.call ? 'Next step' : 'Nothing is planned yet'}</h2>
            {l.call && <p className="mt-2 text-lg">{l.call.mode === 'video' ? 'Video call' : 'Phone call'} on <b>{longDay(l.call.when)} at {clock(l.call.when)}</b>. <Link href="/hq/meetings" className="link">Open meetings</Link></p>}
            {tasks.length > 0 && <ul className="mt-2 divide-y divide-line">{tasks.map((t) => { const late = !!t.due && t.due < inDays(0); return <li key={t.id} className="flex flex-wrap items-center gap-x-5 gap-y-2 py-3"><div className="min-w-0 flex-1 basis-56"><p className="text-lg">{t.body}</p><p className={cx('text-sm', late ? 'font-medium text-red' : 'text-muted')}>{dueText(t.due, late)}</p></div>{edit && <Button small onClick={() => router.put(`/hq/tasks/${t.id}`, {}, { preserveScroll: true })} kind={t === tasks[0] ? 'main' : 'line'}>Done<span className="sr-only">: {t.body}</span></Button>}</li>; })}</ul>}
            {edit && (!tasks.length || more ? form : <button type="button" className="link mt-2 min-h-11" onClick={() => setMore(true)}>Add another step</button>)}
            {!edit && !tasks.length && !l.call && <p className="mt-2 text-muted">The sales team will plan it.</p>}
        </section></Brackets>
    );
}

function Extra({ id }: { id: number }) {
    const [open, setOpen] = useState(false);
    const f = useForm({ text: '', amount: '', cost: false });
    return <><button type="button" className="link mt-2 min-h-11" onClick={() => setOpen(true)}>Invoice something else</button><Dialog open={open} onClose={() => setOpen(false)} title="Invoice something else"><form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post(`/hq/leads/${id}/invoices`); }}><Field autoFocus label="What is it for?" required maxLength={200} value={f.data.text} onChange={(e) => f.setData('text', e.target.value)} error={f.errors.text} /><Field label="Amount, excluding VAT" required before="R" inputMode="decimal" value={f.data.amount} onChange={(e) => f.setData('amount', e.target.value.replace(/[^\d.]/g, ''))} error={f.errors.amount} /><Tick checked={f.data.cost} onChange={(e) => f.setData('cost', e.target.checked)}>This is a cost we pass on, so nobody earns on it</Tick><Button type="submit" busy={f.processing} className="w-full">Make the invoice</Button><p className="text-sm text-muted">You check it before it goes out.</p></form></Dialog></>;
}

function Log({ id, kinds }: { id: number; kinds: Record<string, string> }) {
    const f = useForm({ kind: 'call', body: '', next: '', next_on: inDays(2) });
    const file = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);
    const [bad, setBad] = useState('');
    return (
        <form className="panel p-5 sm:p-6" onSubmit={(e) => { e.preventDefault(); f.transform((d) => ({ ...d, next_on: d.next ? d.next_on : null })); f.post(`/hq/leads/${id}/log`, { preserveScroll: true, onSuccess: () => f.reset() }); }}>
            <h2 className="text-xl">What just happened?</h2>
            <div role="group" aria-label="Kind" className="mt-3 flex flex-wrap gap-2">{Object.entries(kinds).map(([k, l]) => <button key={k} type="button" aria-pressed={f.data.kind === k} onClick={() => f.setData('kind', k)} className={cx('min-h-10 rounded-ctl border-[1.5px] px-3.5 font-medium', f.data.kind === k ? 'border-navy bg-navy text-white' : 'border-field hover:border-navy')}>{l}</button>)}</div>
            <div className="mt-4"><Area label="In a line or two" rows={3} maxLength={5000} value={f.data.body} onChange={(e) => f.setData('body', e.target.value)} error={f.errors.body} /></div>
            {f.data.body && <div className="mt-4 grid gap-4 sm:grid-cols-[1fr_170px]"><Field label="What happens next?" optional maxLength={300} value={f.data.next} onChange={(e) => f.setData('next', e.target.value)} error={f.errors.next} /><Field label="By" type="date" value={f.data.next_on} onChange={(e) => f.setData('next_on', e.target.value)} error={f.errors.next_on} /></div>}
            <div className="mt-4 flex flex-wrap items-center gap-3"><Button type="submit" kind="line" busy={f.processing} disabled={!f.data.body.trim()}>Add to the story</Button><Button kind="line" busy={busy} onClick={() => file.current?.click()}><Paperclip size={18} aria-hidden />Add a file</Button><input ref={file} type="file" aria-label="Choose a file" className="sr-only" tabIndex={-1} accept=".pdf,.docx,.xlsx,.pptx,.csv,.txt,.jpg,.jpeg,.png" onChange={(e) => { const x = e.target.files?.[0]; if (x) router.post(`/hq/leads/${id}/files`, { file: x }, { preserveScroll: true, forceFormData: true, onStart: () => { setBusy(true); setBad(''); }, onError: (m) => setBad(m.file ?? 'That file could not be added.'), onFinish: () => { setBusy(false); if (file.current) file.current.value = ''; } }); }} />{bad && <p role="alert" className="font-medium text-red">{bad}</p>}</div>
        </form>
    );
}

function Details({ l, agents, owners, services, edit, from }: { l: Props['lead']; agents: Opt[]; owners: Opt[]; services: Opt[]; edit: boolean; from: string }) {
    const put = (d: Record<string, string | number | null>) => router.put(`/hq/leads/${l.id}`, d, { preserveScroll: true });
    const [value, setValue] = useState(l.value?.toString() ?? '');
    const save = () => { if (value !== (l.value?.toString() ?? '')) put({ value: value === '' ? null : Number(value) }); };
    if (!edit) return <section className="panel p-5 sm:p-6"><h2 className="text-lg">Details</h2><p className="mt-2">{l.service ?? 'Service not chosen'}. {l.owner ?? 'Nobody owns this yet'}. {l.value !== null && rand(l.value)}</p><p className="text-sm text-muted">{from}. Since {day(l.created)}</p></section>;
    return (
        <section className="panel space-y-4 p-5 sm:p-6"><h2 className="text-lg">Details</h2>
            <Select label="Who looks after them?" value={l.ownerId ?? ''} onChange={(e) => put({ owner_id: e.target.value ? Number(e.target.value) : null })}><option value="">Nobody yet</option>{owners.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}</Select>
            {agents.length > 0 && <Select label="Agent" help={l.agentId ? (l.agentHow === 'found' ? 'They found this client.' : 'We gave them this lead.') : undefined} value={l.agentId ?? ''} onChange={(e) => router.put(`/hq/leads/${l.id}/agent`, { agent_id: e.target.value ? Number(e.target.value) : null }, { preserveScroll: true })}><option value="">No agent</option>{agents.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}</Select>}
            <Select label="What do they need?" value={l.serviceId ?? ''} onChange={(e) => put({ service_id: e.target.value ? Number(e.target.value) : null })}><option value="">Not sure yet</option>{services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select>
            <Field label="Likely value" optional before="R" inputMode="numeric" value={value.replace(/\B(?=(\d{3})+(?!\d))/g, ',')} onChange={(e) => setValue(e.target.value.replace(/\D/g, ''))} onBlur={save} onKeyDown={(e) => e.key === 'Enter' && save()} />
            <p className="border-t border-line pt-4 text-sm text-muted">How they found us: {from}. Since {day(l.created)}. {l.stuck && <Tag tone="warn">{l.days} days in this stage</Tag>}</p>
        </section>
    );
}
