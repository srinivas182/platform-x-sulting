import { ListEditor } from '@/components/lines-editor';
import { Area, Brackets, Button, ButtonLink, cx, Dialog, Field, Select, Tag, Tick } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { type Content, type Line, type Stage, type Sums, sums, whenText } from '@/lib/proposal';
import { day, dayTime, money, useShared } from '@/lib/shared';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, CircleAlert, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { type P, tone } from './proposals';

type Props = {
    proposal: P & { content: Content; terms: string; discount: number; vatRate: number; revision: number; validDays: number; token: string; sums: Sums; why: string[]; cleared: boolean; approver: string | null; note: string | null; signature: { name: string; role: string; at: string; hash: string } | null; declined: string | null; public: boolean };
    comments: { id: number; mine: boolean; name: string; body: string; when: string }[]; invoices: { id: number; number: string | null; label: string; total: number; state: string; on: string | null }[]; states: Record<string, string>; missing: string | null; hasEmail: boolean; drafter: number | null; helpers: { id: number; name: string }[]; work: number | null;
};
const words: Record<string, string> = { draft: 'Draft', review: 'Waiting for approval', sent: 'With the client', accepted: 'Accepted', declined: 'Declined', expired: 'Expired' };

export default function ProposalPage({ proposal: p, comments, invoices, states, missing, hasEmail, drafter, helpers, work }: Props) {
    const { me } = useShared();
    const pageErrors = usePage().props.errors as Record<string, string>;
    const can = !!me?.can.includes('proposals.edit');
    const approve = !!me?.can.includes('proposals.approve');
    const writes = can || !!me?.can.includes('proposals.draft');
    const edit = writes && (p.status === 'draft' || p.status === 'review');
    const f = useForm({ title: p.title, content: p.content, terms: p.terms, discount: p.discount.toString(), valid_days: p.validDays });
    const e = { ...pageErrors, ...(f.errors as Record<string, string>) };
    const c = f.data.content;
    const set = (x: Partial<Content>) => f.setData('content', { ...c, ...x });
    const live = edit ? sums(c.lines, Number(f.data.discount) || 0, p.vatRate) : p.sums;
    const save = (then?: () => void) => { f.transform((d) => ({ ...d, discount: Number(d.discount) || 0, revision: p.revision })); f.put(`/hq/proposals/${p.id}`, { preserveScroll: true, onSuccess: () => { f.setDefaults(); then?.(); } }); };
    const [open, setOpen] = useState<'send' | 'decide' | 'reopen' | null>(null);
    useEffect(() => { const leave = (x: BeforeUnloadEvent) => { if (f.isDirty) x.preventDefault(); }; window.addEventListener('beforeunload', leave); return () => window.removeEventListener('beforeunload', leave); }, [f.isDirty]);
    const share = c.stages.reduce((a, s) => a + (Number(s.percent) || 0), 0);
    return (
        <HqLayout title={p.title} lead={<><Link href="/hq/proposals" className="link">Proposals</Link>. {p.company ?? p.name}, {p.reference}. {me?.can.includes('leads.view') && <Link href={`/hq/leads/${p.leadId}`} className="link">Open the lead</Link>}</>} action={<Tag tone={tone[p.status as keyof typeof tone]}>{words[p.status]}</Tag>}>
            <div className="grid items-start gap-6 xl:grid-cols-[1fr_370px]">
                <div className="min-w-0 space-y-6">
                    {edit ? <>
                        <section className="panel space-y-5 p-5 sm:p-6"><Field label="Title" required maxLength={160} value={f.data.title} onChange={(x) => f.setData('title', x.target.value)} error={e.title} /><Area label="In short" help="Their problem first, in their words." rows={4} maxLength={2000} value={c.summary} onChange={(x) => set({ summary: x.target.value })} error={e['content.summary']} /></section>
                        <section className="panel p-5 sm:p-6"><h2 className="mb-3 text-xl">Price</h2><Lines lines={c.lines} set={(lines) => set({ lines })} e={e} /><div className="mt-5 grid gap-5 sm:grid-cols-2"><Field label="Discount" after="%" inputMode="decimal" value={f.data.discount} onChange={(x) => f.setData('discount', x.target.value.replace(/[^\d.]/g, ''))} error={e.discount} /><Field label="Open for" after="days" type="number" min={1} max={120} value={f.data.valid_days} onChange={(x) => f.setData('valid_days', Number(x.target.value))} error={e.valid_days} /></div></section>
                        <section className="panel p-5 sm:p-6"><h2 className="text-xl">When they pay</h2><p className={cx('mb-3', Math.abs(share - 100) < 0.001 ? 'text-muted' : 'font-medium text-red')} role="status">{Math.abs(share - 100) < 0.001 ? 'The payments add up to 100%.' : `The payments add up to ${+share.toFixed(2)}%. They must add up to 100%.`}</p>{e.stages && <p className="mb-2 font-medium text-red">{e.stages}</p>}<Stages stages={c.stages} set={(stages) => set({ stages })} e={e} /></section>
                        <section className="panel space-y-6 p-5 sm:p-6"><h2 className="text-xl">The work</h2><ListEditor label="What they get" items={c.scope} set={(scope) => set({ scope })} error={e['content.scope'] ?? e['content.scope.0']} /><ListEditor label="What is not included" items={c.exclusions} set={(exclusions) => set({ exclusions })} /><ListEditor label="What we are assuming" items={c.assumptions} set={(assumptions) => set({ assumptions })} />
                            <fieldset><legend className="font-semibold">How it will go</legend><div className="mt-2 space-y-3">{c.timeline.map((t, n) => { const put = (x: object) => set({ timeline: c.timeline.map((y, i) => (i === n ? { ...y, ...x } : y)) }); return <div key={n} className="grid grid-cols-[1fr_44px] gap-2 sm:grid-cols-[180px_1fr_44px]"><input aria-label={`Step ${n + 1}`} className="field" maxLength={120} value={t.title} onChange={(x) => put({ title: x.target.value })} /><button type="button" aria-label={`Remove step ${n + 1}`} onClick={() => set({ timeline: c.timeline.filter((_, i) => i !== n) })} className="grid size-11 place-items-center sm:order-last"><Trash2 size={18} /></button><textarea rows={1} aria-label={`What happens in step ${n + 1}`} className="field field-sizing-content col-span-2 min-h-0 resize-none sm:col-span-1" maxLength={400} value={t.text} onChange={(x) => put({ text: x.target.value.replace(/\n/g, ' ') })} /></div>; })}</div><Button small kind="line" className="mt-3" onClick={() => set({ timeline: [...c.timeline, { title: '', text: '' }] })}>Add a step</Button></fieldset></section>
                        <section className="panel p-5 sm:p-6"><Area label="Terms" help="Changing these means an administrator must approve the proposal." rows={12} maxLength={20000} value={f.data.terms} onChange={(x) => f.setData('terms', x.target.value)} error={e.terms} /></section>
                    </> : <Read c={p.content} terms={p.terms} />}
                    <Talk id={p.id} comments={comments} can={can} />
                </div>
                <div className="space-y-6 xl:sticky xl:top-6">
                    <Brackets><section className="bg-white p-5 sm:p-6"><h2 className="text-lg">{p.status === 'accepted' ? 'Signed' : 'Total'}</h2><Total s={live} discount={Number(edit ? f.data.discount : p.discount)} vat={p.vatRate} />
                        {e.send && <p role="alert" className="mt-4 font-medium text-red">{e.send}</p>}
                        {p.status === 'draft' && p.note && <p className="mt-4 rounded-ctl bg-gold-wash p-3 text-gold-deep"><b>Sent back:</b> {p.note}</p>}
                        {edit && !p.cleared && !f.isDirty && p.status === 'draft' && <div className="mt-4 rounded-ctl bg-wash p-3 text-sm"><b>This needs approval because:</b><ul className="mt-1 list-disc pl-5">{p.why.map((w) => <li key={w}>{w}</li>)}</ul></div>}
                        {p.status === 'draft' && p.cleared && p.approver && <p className="mt-4 flex gap-2 text-green"><Check size={20} aria-hidden />Approved by {p.approver}</p>}
                        {p.status === 'sent' && <p className="mt-4">{p.opened ? `Opened ${p.opens === 1 ? 'once' : `${p.opens} times`}, first on ${dayTime(p.opened)}.` : 'The client has not opened it yet.'} {p.until && `They can accept until ${day(p.until)}.`}</p>}
                        {p.signature && <p className="mt-4"><b>{p.signature.name}</b>, {p.signature.role}<br />{dayTime(p.signature.at)}<span className="mt-1 block text-xs break-all text-muted">Fingerprint {p.signature.hash}</span></p>}
                        {p.declined && <p className="mt-4"><b>They said:</b> {p.declined}</p>}
                        <div className="mt-5 grid gap-2.5">
                            {edit && f.isDirty && <Button busy={f.processing} onClick={() => save()}>Save</Button>}
                            {can && edit && !f.isDirty && p.status === 'draft' && <Button disabled={!!missing || !hasEmail} onClick={() => setOpen('send')}>{p.cleared ? 'Send to the client' : 'Ask for approval'}</Button>}
                            {p.status === 'review' && !f.isDirty && (approve ? <Button onClick={() => setOpen('decide')}>Approve or send back</Button> : <p className="text-muted">An administrator has been told.</p>)}
                            {can && ['sent', 'declined', 'expired'].includes(p.status) && <Button kind="line" onClick={() => setOpen('reopen')}>Change it</Button>}
                            {p.status !== 'draft' && p.status !== 'review' && <ButtonLink kind="line" href={`${typeof window === 'undefined' ? '' : window.location.origin}/proposals/${p.token}`}>See what the client sees</ButtonLink>}
                            <a className="btn btn-line" href={`/hq/proposals/${p.id}/copy`}>{p.signature ? 'Download the signed copy' : 'Download as a PDF'}</a>
                        </div>
                        {edit && missing && <p className="mt-3 flex gap-2 text-sm text-gold-deep"><CircleAlert size={18} className="mt-0.5 shrink-0" aria-hidden /><span>{missing} <Link href="/hq/settings" className="font-semibold underline">Open settings</Link></span></p>}
                        {edit && !hasEmail && <p className="mt-3 text-sm text-gold-deep">This person has no email address yet. Add it on their page.</p>}
                    </section></Brackets>
                    {p.public && <p className="rounded-ctl bg-gold-wash p-4 text-gold-deep">Public sector client. Nobody can earn a referral reward on this work.</p>}
                    {work && <ButtonLink kind="line" className="w-full" href={`/hq/engagements/${work}`}>Open the client work</ButtonLink>}
                    {can && edit && helpers.length > 0 && <section className="panel p-5 sm:p-6"><Select label="Ask a consultant to help write it" help="They can change the words and prices. Only you can send it." value={drafter ?? ''} onChange={(x) => router.put(`/hq/proposals/${p.id}/helper`, { drafter_id: x.target.value || null }, { preserveScroll: true })}><option value="">Nobody</option>{helpers.map((h) => <option key={h.id} value={h.id}>{h.name}</option>)}</Select></section>}
                    {invoices.length > 0 && <section className="panel p-5 sm:p-6"><h2 className="text-lg">Invoices</h2><ul className="mt-2 divide-y divide-line">{invoices.map((i) => <li key={i.id} className="py-3"><Link href={`/hq/invoices/${i.id}`} className="link">{i.label}</Link><p className="text-sm text-muted">{i.number ?? (i.on ? `Goes out on ${day(i.on)}` : 'Not sent yet')}, {money(i.total)}{i.number && `. ${states[i.state]}`}</p></li>)}</ul></section>}
                </div>
            </div>
            <Dialog open={open === 'send'} onClose={() => setOpen(null)} title={p.cleared ? 'Send this to the client?' : 'Ask for approval?'}><p>{p.cleared ? `${p.name} gets an email with a private link. They can read it, ask questions and sign online.` : 'An administrator reads it and approves it, or sends it back with a note.'}</p><div className="mt-5 flex gap-3"><Button onClick={() => router.post(`/hq/proposals/${p.id}/send`, {}, { preserveScroll: true, onFinish: () => setOpen(null) })}>{p.cleared ? 'Send it' : 'Ask for approval'}</Button><Button kind="line" onClick={() => setOpen(null)}>Not yet</Button></div></Dialog>
            <Dialog open={open === 'reopen'} onClose={() => setOpen(null)} title="Change this proposal?"><p>{p.status === 'sent' ? 'The client cannot accept it until you send it again. Their link stays the same.' : 'You can change it and send it again with the same link.'}</p><div className="mt-5 flex gap-3"><Button onClick={() => router.post(`/hq/proposals/${p.id}/reopen`, {}, { preserveScroll: true, preserveState: false })}>Change it</Button><Button kind="line" onClick={() => setOpen(null)}>Leave it</Button></div></Dialog>
            <Dialog open={open === 'decide'} onClose={() => setOpen(null)} title="Approve this proposal?"><Decide p={p} done={() => setOpen(null)} /></Dialog>
        </HqLayout>
    );
}

export function Total({ s, discount, vat }: { s: Sums; discount: number; vat: number }) {
    return <dl className="mt-3 space-y-1.5">{s.discount > 0 && <><Row l="Before discount" v={money(s.subtotal)} /><Row l={`Discount, ${discount}%`} v={`-${money(s.discount)}`} /></>}{vat > 0 && <><Row l="Excluding VAT" v={money(s.subtotal - s.discount)} /><Row l={`VAT, ${vat}%`} v={money(s.vat)} /></>}<div className="flex items-baseline justify-between gap-4 border-t-2 border-navy pt-2.5"><dt className="font-semibold">Total</dt><dd className="font-display text-2xl font-semibold text-navy">{money(s.total)}</dd></div>{vat <= 0 && <p className="text-sm text-muted">No VAT is charged.</p>}</dl>;
}
const Row = ({ l, v }: { l: string; v: string }) => <div className="flex justify-between gap-4"><dt>{l}</dt><dd>{v}</dd></div>;

function Lines({ lines, set, e }: { lines: Line[]; set: (l: Line[]) => void; e: Record<string, string> }) {
    return <div className="space-y-4">{lines.map((l, n) => { const put = (x: Partial<Line>) => set(lines.map((y, i) => (i === n ? { ...y, ...x } : y))); return <div key={n} className="grid grid-cols-[1fr_44px] items-end gap-3 border-t border-line pt-4 sm:grid-cols-[1fr_90px_160px_44px]"><div className="col-span-2 sm:col-span-1"><Field label="What" maxLength={200} value={l.text} onChange={(x) => put({ text: x.target.value })} error={e[`content.lines.${n}.text`]} /></div><div className="col-span-2 grid grid-cols-[90px_1fr] gap-3 sm:contents"><Field label="Number" type="number" min={1} max={999} value={l.qty} onChange={(x) => put({ qty: Math.max(1, Number(x.target.value) || 1) })} /><Field label="Each, excluding VAT" before="R" inputMode="decimal" value={l.each === 0 ? '' : String(l.each).replace(/\B(?=(\d{3})+(?!\d))/g, ',')} onChange={(x) => put({ each: Number(x.target.value.replace(/[^\d.]/g, '')) || 0 })} error={e[`content.lines.${n}.each`]} /></div><button type="button" aria-label={`Remove price line ${n + 1}`} disabled={lines.length === 1} onClick={() => set(lines.filter((_, i) => i !== n))} className="grid size-11 place-items-center disabled:opacity-25"><Trash2 size={18} /></button><div className="col-span-full -mt-2"><Tick checked={!!l.cost} onChange={(x) => put({ cost: x.target.checked })}>A cost we pass on, so nobody earns on it</Tick></div></div>; })}<Button small kind="line" onClick={() => set([...lines, { text: '', qty: 1, each: 0 }])}><Plus size={17} aria-hidden />Add a price line</Button></div>;
}

function Stages({ stages, set, e }: { stages: Stage[]; set: (s: Stage[]) => void; e: Record<string, string> }) {
    return <div className="space-y-4">{stages.map((s, n) => { const put = (x: Partial<Stage>) => set(stages.map((y, i) => (i === n ? { ...y, ...x } : y))); return <div key={n} className="grid items-end gap-3 border-t border-line pt-4 sm:grid-cols-[1fr_110px_210px_44px]"><Field label="Payment" maxLength={120} value={s.label} onChange={(x) => put({ label: x.target.value })} error={e[`content.stages.${n}.label`]} /><Field label="Share" after="%" type="number" min={0} max={100} step="0.01" value={s.percent} onChange={(x) => put({ percent: Number(x.target.value) })} /><div><Select label="When" value={s.when} onChange={(x) => put({ when: x.target.value as Stage['when'], on: null, months: 1 })}><option value="accept">When they accept</option><option value="later">When we decide</option><option value="date">On a date</option><option value="monthly">Monthly</option></Select></div><button type="button" aria-label={`Remove payment ${n + 1}`} disabled={stages.length === 1} onClick={() => set(stages.filter((_, i) => i !== n))} className="grid size-11 place-items-center disabled:opacity-25"><Trash2 size={18} /></button>{s.when === 'date' && <Field label="Date" type="date" value={s.on ?? ''} onChange={(x) => put({ on: x.target.value })} error={e[`content.stages.${n}.on`]} />}{s.when === 'monthly' && <Field label="How many months" type="number" min={1} max={36} value={s.months} onChange={(x) => put({ months: Math.max(1, Number(x.target.value) || 1) })} />}</div>; })}<Button small kind="line" disabled={stages.length >= 12} onClick={() => set([...stages, { label: '', percent: 0, when: 'later', on: null, months: 1 }])}><Plus size={17} aria-hidden />Add a payment</Button></div>;
}

export function Read({ c, terms }: { c: Content; terms: string }) {
    const list = (t: string, x: string[]) => x.length > 0 && <section><h2 className="text-xl">{t}</h2><ul className="mt-2 list-disc space-y-1.5 pl-5">{x.map((y) => <li key={y}>{y}</li>)}</ul></section>;
    return <div className="panel space-y-8 p-5 sm:p-8"><p className="text-lg whitespace-pre-line">{c.summary}</p>{list('What you get', c.scope)}{c.timeline.length > 0 && <section><h2 className="text-xl">How it will go</h2><ol className="mt-3 space-y-3">{c.timeline.map((t) => <li key={t.title} className="border-l-[3px] border-navy pl-4"><b>{t.title}</b><p>{t.text}</p></li>)}</ol></section>}{list('What is not included', c.exclusions)}{list('What we are assuming', c.assumptions)}<section><h2 className="text-xl">When you pay</h2><ul className="mt-2 divide-y divide-line">{c.stages.map((s) => <li key={s.label} className="flex justify-between gap-5 py-2.5"><span>{s.label}<span className="block text-sm text-muted">{whenText(s, day)}</span></span><b>{s.percent}%</b></li>)}</ul></section><details><summary className="min-h-11 text-xl font-semibold text-navy">Terms</summary><p className="mt-2 whitespace-pre-line">{terms}</p></details></div>;
}

function Talk({ id, comments, can }: { id: number; comments: Props['comments']; can: boolean }) {
    const f = useForm({ body: '' });
    if (!comments.length) return null;
    return <section className="panel p-5 sm:p-6"><h2 className="text-xl">Questions from the client</h2><ul className="mt-4 space-y-4">{comments.map((c) => <li key={c.id} className={cx('max-w-[85%] rounded-box p-4', c.mine ? 'ml-auto bg-blue-wash' : 'bg-wash')}><p className="whitespace-pre-line">{c.body}</p><p className="mt-1 text-sm text-muted">{c.name}, {dayTime(c.when)}</p></li>)}</ul>{can && <form className="mt-5 space-y-3" onSubmit={(e) => { e.preventDefault(); f.post(`/hq/proposals/${id}/reply`, { preserveScroll: true, onSuccess: () => f.reset() }); }}><Area label="Your answer" rows={3} maxLength={3000} value={f.data.body} onChange={(e) => f.setData('body', e.target.value)} error={f.errors.body} /><Button type="submit" kind="line" busy={f.processing} disabled={!f.data.body.trim()}>Send the answer</Button></form>}</section>;
}

function Decide({ p, done }: { p: Props['proposal']; done: () => void }) {
    const f = useForm({ note: '' });
    const go = (yes: boolean) => { f.transform((d) => ({ ...d, yes, revision: p.revision })); f.post(`/hq/proposals/${p.id}/decide`, { preserveScroll: true, onSuccess: done }); };
    return <div className="space-y-5"><div><b>It needs approval because:</b><ul className="mt-1 list-disc pl-5">{p.why.map((w) => <li key={w}>{w}</li>)}</ul></div><Area label="Note" help="Needed if you send it back." optional rows={3} maxLength={500} value={f.data.note} onChange={(e) => f.setData('note', e.target.value)} error={f.errors.note} /><div className="flex flex-wrap gap-3"><Button busy={f.processing} onClick={() => go(true)}>Approve {money(p.sums.total)}</Button><Button kind="line" busy={f.processing} onClick={() => go(false)}>Send it back</Button></div><p className="text-sm text-muted">If anyone changes it after this, it must be approved again.</p></div>;
}
