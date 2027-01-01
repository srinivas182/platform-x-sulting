import { PageError } from '@/components/earn';
import { Area, Brackets, Button, cx, Dialog, Field, Select, Tag, Tick } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, rand, useShared } from '@/lib/shared';
import { Link, router, useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { agentTone } from './agents';

type A = { id: number; name: string; email: string | null; phone: string | null; personId: number; area: string | null; about: string | null; status: keyof typeof agentTone; when: string; reason: string | null; checked: { by: string; when: string; note: string } | null; contract: { on: string; file: string | null } | null; joined: boolean; training: { done: number; of: number }; approved: { by: string; when: string } | null; target: number | null };
type Props = { agent: A; leads: { id: number; name: string; stage: string; open: boolean }[]; others: { id: number; name: string }[]; statuses: Record<string, string> };
type What = 'checks' | 'contract' | 'decline' | 'suspend';

export default function AgentPage({ agent: a, leads, others, statuses }: Props) {
    const { me } = useShared();
    const can = !!me?.can.includes('agents.manage');
    const [act, setAct] = useState<What | null>(null);
    const post = (to: string) => router.post(`/hq/agents/${a.id}/${to}`, {}, { preserveScroll: true });
    const trained = a.training.done === a.training.of;
    const steps: { title: string; done: boolean; text: ReactNode; button?: ReactNode }[] = [
        { title: 'Check who they are', done: !!a.checked, text: a.checked ? `${a.checked.note} (${a.checked.by}, ${day(a.checked.when)})` : 'Identity, references, and no link to another client or partner.', button: <Button onClick={() => setAct('checks')}>Record the checks</Button> },
        { title: 'Signed contract', done: !!a.contract, text: a.contract ? <>Signed {day(a.contract.on)}{a.contract.file && can && <>, <a className="link" href={`/hq/agents/${a.id}/contract`}>{a.contract.file}</a></>}</> : 'Ask your lawyer for the agent contract. It sets the rules and the rates.', button: <Button onClick={() => setAct('contract')}>Add the contract</Button> },
        { title: 'Training', done: trained && a.status !== 'applied', text: a.status === 'applied' ? 'They get an email and finish five short lessons.' : `${a.training.done} of ${a.training.of} lessons finished${a.joined ? '' : '. They have not signed in yet'}`, button: a.status === 'applied' ? <Button onClick={() => post('train')}>Open the training</Button> : undefined },
        { title: 'Your approval', done: !!a.approved && a.status !== 'suspended', text: a.approved ? `${a.approved.by}, ${day(a.approved.when)}` : 'Their page opens only after this.', button: <Button onClick={() => post('approve')}>Approve this agent</Button> },
    ];
    const at = steps.findIndex((s) => !s.done);
    const early = ['applied', 'training'].includes(a.status);
    return (
        <HqLayout title={a.name} lead={<><Link className="link" href="/hq/agents">Agents</Link>. {a.area}</>} action={<div className="flex items-center gap-3"><Tag tone={agentTone[a.status]}>{statuses[a.status]}</Tag>{can && a.status === 'active' && <Button kind="line" onClick={() => setAct('suspend')}>Suspend</Button>}{can && early && <Button kind="line" onClick={() => setAct('decline')}>Decline</Button>}</div>}>
            <PageError name="step" />
            {a.reason && <p className="mb-6 rounded-ctl bg-gold-wash p-4 text-gold-deep">{statuses[a.status]}: {a.reason}</p>}
            {a.status === 'suspended' && can && <div className="mb-6"><Button kind="line" onClick={() => post('approve')}>Open their access again</Button></div>}
            <div className="grid items-start gap-6 xl:grid-cols-[1fr_350px]">
                <div className="min-w-0 space-y-6">
                    {early && <Brackets><section className="bg-white p-5 sm:p-7"><h2 className="text-xl">Before they start</h2><ol className="mt-4 space-y-5">{steps.map((s, n) => <li key={s.title} className="flex gap-4"><span className={cx('grid size-9 shrink-0 place-items-center rounded-full font-semibold', s.done ? 'bg-green-wash text-green' : n === at ? 'bg-navy text-white' : 'bg-[#e9eef6] text-muted')}>{s.done ? <Check size={19} aria-label="Finished" /> : n + 1}</span><div className="min-w-0 flex-1"><h3 className="text-lg">{s.title}</h3><p className="text-muted">{s.text}</p>{can && n === at && s.button && <div className="mt-3">{s.button}</div>}</div></li>)}</ol></section></Brackets>}
                    {!early && <section className="panel p-5 sm:p-6"><h2 className="text-xl">Leads</h2>{leads.length ? <ul className="mt-2 divide-y divide-line">{leads.map((l) => <li key={l.id} className="flex items-center justify-between gap-4 py-3"><Link className="link" href={`/hq/leads/${l.id}`}>{l.name}</Link><span className="text-sm text-muted">{l.stage}</span></li>)}</ul> : <p className="mt-2 text-muted">None yet.</p>}</section>}
                    {a.about && <section className="panel p-5 sm:p-6"><h2 className="text-lg">What they wrote</h2><p className="mt-2 break-words whitespace-pre-line">{a.about}</p></section>}
                </div>
                <div className="space-y-6">
                    <section className="panel p-5 sm:p-6"><h2 className="text-lg">Reach them</h2><ul className="mt-2">{a.phone && <li><a className="link inline-flex min-h-9 items-center" href={`tel:${a.phone.replace(/[^\d+]/g, '')}`}>{a.phone}</a></li>}{a.email && <li><a className="link inline-flex min-h-9 items-center break-all" href={`mailto:${a.email}`}>{a.email}</a></li>}</ul><p className="mt-2 text-sm text-muted">Applied {day(a.when)}</p></section>
                    {!early && a.status !== 'declined' && <><Target a={a} can={can} /><section className="panel p-5 sm:p-6"><h2 className="text-lg">On file</h2><dl className="mt-1 divide-y divide-line">{steps.map((s) => <div key={s.title} className="py-2.5"><dt className="text-sm text-muted">{s.title}</dt><dd className="break-words">{s.text}</dd></div>)}</dl></section></>}
                </div>
            </div>
            <Dialog open={!!act} onClose={() => setAct(null)} title={act ? { checks: 'What did you check?', contract: 'The signed contract', decline: `Decline ${a.name}?`, suspend: `Suspend ${a.name}?` }[act] : ''}>{act && <Act a={a} what={act} others={others} open={leads.filter((l) => l.open).length} done={() => setAct(null)} />}</Dialog>
        </HqLayout>
    );
}

function Target({ a, can }: { a: A; can: boolean }) {
    const [v, setV] = useState(a.target?.toString() ?? '');
    const save = () => { if (v !== (a.target?.toString() ?? '')) router.put(`/hq/agents/${a.id}/target`, { target: v === '' ? null : Number(v) }, { preserveScroll: true }); };
    return <section className="panel p-5 sm:p-6">{can ? <Field label="Monthly target" optional help="Money their clients pay us, excluding VAT." before="R" inputMode="numeric" value={v.replace(/\B(?=(\d{3})+(?!\d))/g, ',')} onChange={(e) => setV(e.target.value.replace(/\D/g, ''))} onBlur={save} onKeyDown={(e) => e.key === 'Enter' && save()} /> : <><h2 className="text-lg">Monthly target</h2><p>{a.target === null ? 'Not set' : rand(a.target)}</p></>}</section>;
}

function Act({ a, what, others, open, done }: { a: A; what: What; others: Props['others']; open: number; done: () => void }) {
    const f = useForm<{ text: string; sure: boolean; on: string; file: File | null; to: string }>({ text: '', sure: false, on: '', file: null, to: '' });
    const e = f.errors as Record<string, string>;
    const send = { checks: () => ({ note: f.data.text, sure: f.data.sure }), contract: () => ({ on: f.data.on, file: f.data.file }), decline: () => ({ reason: f.data.text }), suspend: () => ({ reason: f.data.text, to: f.data.to || null }) }[what];
    return <form className="space-y-5" onSubmit={(x) => { x.preventDefault(); f.transform(send); f.post(`/hq/agents/${a.id}/${what}`, { preserveScroll: true, forceFormData: what === 'contract', onSuccess: done }); }}>
        {what === 'suspend' && <><p>They lose access the moment you press the button. Their records and earnings stay.</p>{open > 0 && <Select label={open === 1 ? 'Who takes their open lead?' : `Who takes their ${open} open leads?`} value={f.data.to} onChange={(x) => f.setData('to', x.target.value)}><option value="">Our own team</option>{others.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}</Select>}</>}
        {what === 'decline' && <p>No email goes out. Please phone or write to them yourself.</p>}
        {what === 'contract' ? <><Field label="Signed on" type="date" required value={f.data.on} onChange={(x) => f.setData('on', x.target.value)} error={e.on} /><Field label="The contract" help="PDF or a clear photo." type="file" required accept=".pdf,.docx,.jpg,.jpeg,.png" onChange={(x) => f.setData('file', x.target.files?.[0] ?? null)} error={e.file} /></> : <Area autoFocus label={what === 'checks' ? 'What you checked' : 'Why?'} help={what === 'checks' ? 'Do not type ID numbers here.' : what === 'suspend' ? 'They see this.' : undefined} rows={3} maxLength={what === 'checks' ? 500 : 300} value={f.data.text} onChange={(x) => f.setData('text', x.target.value)} error={e.note ?? e.reason} />}
        {what === 'checks' && <Tick checked={f.data.sure} onChange={(x) => f.setData('sure', x.target.checked)} error={e.sure}>I saw proof of who they are</Tick>}
        <Button type="submit" busy={f.processing} className="w-full">{{ checks: 'Save', contract: 'Store the contract', decline: 'Decline', suspend: 'Suspend now' }[what]}</Button>
    </form>;
}
