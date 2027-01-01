import { PageError } from '@/components/earn';
import { Area, Brackets, Button, cx, Dialog, Field, Select, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { dayTime, money, rand, useShared } from '@/lib/shared';
import { Link, router, useForm } from '@inertiajs/react';
import { Check, CircleAlert } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { campaignTone } from './campaigns';

type Opt = { id: number; name: string };
type C = { id: number; name: string; channel: 'email' | 'whatsapp'; goal: string; audience: { who: string; services: number[]; sectors: number[] }; subject: string | null; subject_b: string | null; body: string | null; button: string | null; link: string | null; template_id: number | null; status: keyof typeof campaignTone; asked_by: string | null; approved_by: string | null; note: string | null; sendAt: string | null; tested: boolean; startedAt: string | null };
type V = { subject: string; sent: number; clicked: number };
type Results = { steps: { label: string; n: number }[]; money: number; waiting: number; failed: number; stopped: number; out: { why: string; n: number }[]; versions: { a: V; b: V; says: string } | null; days: number };
type Props = {
    campaign: C; count: { in: number; out: { why: string; n: number }[] } | null; missing: string[]; alone: boolean; limit: number; results: Results | null; preview: string | null; template: string | null; next: string | null; whatsapp: boolean; mayApprove: boolean;
    options: { who: Record<string, string>; goals: Record<string, string>; statuses: Record<string, string>; services: Opt[]; sectors: Opt[]; places: { href: string; label: string; live: boolean }[]; blanks: Record<string, string>; templates: (Opt & { language: string; body: string })[] };
};
const people = (n: number) => (n === 1 ? 'One person' : `${n} people`);

export default function CampaignPage(p: Props) {
    const { campaign: c, count, missing, alone, results, mayApprove, options, next } = p;
    const edit = !!useShared().me?.can.includes('campaigns.edit');
    const [act, setAct] = useState<'send' | 'back' | 'stop' | 'delete' | null>(null);
    const [busy, setBusy] = useState(false);
    const [dirty, setDirty] = useState(false);
    const post = (to: string, d = {}) => router.post(`/hq/campaigns/${c.id}/${to}`, d, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setAct(null); } });
    const draft = c.status === 'draft';
    const when = c.sendAt ? `on ${dayTime(`${c.sendAt}:00+02:00`)}` : next ? `at ${dayTime(next)}, the next allowed time` : 'within a minute';
    const go = mayApprove || alone;
    return (
        <HqLayout title={c.name} lead={<><Link className="link" href="/hq/campaigns">Campaigns</Link>. {c.startedAt ? `Started ${dayTime(c.startedAt)}` : c.channel === 'email' ? 'Email' : 'WhatsApp'}{c.approved_by && `. Approved by ${c.approved_by}`}</>} action={<div className="flex items-center gap-3"><Tag tone={campaignTone[c.status]}>{options.statuses[c.status]}</Tag>{edit && !draft && <Button kind="line" small onClick={() => post('copy')}>Copy</Button>}</div>}>
            <PageError name="send" />
            {c.note && draft && <p className="mb-6 rounded-ctl bg-gold-wash p-4 text-gold-deep">{c.note}</p>}
            {results ? <Report r={results} c={c} stop={edit && c.status === 'sending' ? () => setAct('stop') : undefined} /> : <div className="grid items-start gap-6 xl:grid-cols-[1fr_400px]">
                {draft && edit ? <Edit {...p} onDirty={setDirty} /> : <section className="panel p-5 sm:p-6"><h2 className="text-lg">What goes out</h2><Show {...p} /></section>}
                <div className="space-y-6 xl:sticky xl:top-6">
                    <Brackets><section className="bg-white p-5 sm:p-6" aria-label="Before it goes out"><p className="font-display text-3xl font-semibold text-navy">{people(count?.in ?? 0)}</p><p>{count?.in === 1 ? 'gets' : 'get'} this message</p>
                        {!!count?.out.length && <details className="mt-3"><summary className="min-h-11 cursor-pointer py-2 font-medium text-blue">{people(count.out.reduce((a, o) => a + o.n, 0))} left out</summary><ul className="divide-y divide-line">{count.out.map((o) => <li key={o.why} className="flex justify-between gap-4 py-2"><span>{o.why}</span><b>{o.n}</b></li>)}</ul></details>}
                        {missing.length > 0 && <ul className="mt-4 space-y-2 border-t border-line pt-4">{missing.map((m) => <li key={m} className="flex gap-2.5"><CircleAlert size={19} className="mt-0.5 shrink-0 text-gold-deep" aria-hidden />{m}</li>)}</ul>}
                        {c.tested && c.channel === 'email' && <p className="mt-4 flex gap-2 text-green"><Check size={20} aria-hidden />You tested this version</p>}
                        {edit && <div className="mt-5 grid gap-2.5">
                            {dirty && <p className="text-muted">Save your changes first.</p>}
                            {draft && c.channel === 'email' && <Button kind={c.tested ? 'line' : 'main'} busy={busy} disabled={dirty || !c.subject || !c.body} onClick={() => post('test')}>Send me a test</Button>}
                            {draft && (c.tested || c.channel === 'whatsapp') && <Button disabled={dirty || missing.length > 0 || !count?.in} onClick={() => setAct('send')}>{go ? 'Approve and send' : 'Ask for approval'}</Button>}
                            {c.status === 'review' && (mayApprove ? <Button disabled={missing.length > 0} onClick={() => setAct('send')}>Approve and send</Button> : <p>{c.asked_by} asked an administrator to approve it.</p>)}
                            {c.status === 'approved' && <p>It goes out {when}.</p>}
                            {['review', 'approved'].includes(c.status) && <Button kind="line" onClick={() => setAct('back')}>{mayApprove && c.status === 'review' ? 'Send it back' : 'Take it back to change it'}</Button>}
                        </div>}</section></Brackets>
                    <p className="text-sm text-muted">Nobody gets more than {p.limit} marketing messages in 30 days. Messages go out Monday to Friday 08:00 to 20:00 and Saturday 09:00 to 13:00, never on public holidays.</p>
                    {draft && edit && <button type="button" className="link min-h-11" onClick={() => setAct('delete')}>Delete this draft</button>}
                </div>
            </div>}
            <Dialog open={!!act} onClose={() => setAct(null)} title={act ? { send: go ? `Send to ${count?.in === 1 ? 'one person' : `${count?.in} people`}?` : 'Ask for approval?', back: 'Back to draft?', stop: 'Stop this campaign?', delete: 'Delete this draft?' }[act] : ''}>{act && <Sure act={act} go={go} when={when} busy={busy} need={mayApprove && c.status === 'review'} yes={(note) => act === 'delete' ? router.delete(`/hq/campaigns/${c.id}`) : post(act === 'send' ? 'ask' : act, act === 'back' ? { note } : {})} />}</Dialog>
        </HqLayout>
    );
}

function Sure({ act, go, when, busy, need, yes }: { act: 'send' | 'back' | 'stop' | 'delete'; go: boolean; when: string; busy: boolean; need: boolean; yes: (note: string) => void }) {
    const [note, setNote] = useState('');
    return <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); yes(note); }}><p>{{ send: go ? `It goes out ${when}. You can still stop it, but a message that left cannot come back.` : 'An administrator reads it and decides. Nothing goes out before that.', back: 'Nothing was sent. It needs approval again after a change.', stop: 'Messages that already left cannot come back. The rest will not go out.', delete: 'This cannot be undone.' }[act]}</p>{act === 'back' && <Area label={need ? 'What should change?' : 'Why?'} optional={!need} rows={2} maxLength={300} value={note} onChange={(e) => setNote(e.target.value)} />}<Button type="submit" busy={busy} disabled={act === 'back' && need && !note.trim()} className="w-full">{{ send: go ? 'Approve and send' : 'Ask for approval', back: 'Back to draft', stop: 'Stop it now', delete: 'Delete the draft' }[act]}</Button></form>;
}

function Edit({ campaign: c, options: o, whatsapp, preview, template, onDirty }: Props & { onDirty: (d: boolean) => void }) {
    const f = useForm({ name: c.name, goal: c.goal, audience: c.audience, subject: c.subject ?? '', subject_b: c.subject_b ?? '', body: c.body ?? '', button: c.button ?? '', link: c.link ?? '', template_id: c.template_id ?? '', send_at: c.sendAt ?? '' });
    const e = f.errors as Record<string, string>;
    const [two, setTwo] = useState(!!c.subject_b);
    const body = useRef<HTMLTextAreaElement>(null);
    useEffect(() => onDirty(f.isDirty), [f.isDirty, onDirty]);
    const text = (k: 'name' | 'subject' | 'subject_b' | 'button') => ({ value: f.data[k], onChange: (x: { target: { value: string } }) => f.setData(k, x.target.value), error: e[k] });
    const flip = (k: 'services' | 'sectors', id: number) => f.setData('audience', { ...f.data.audience, [k]: f.data.audience[k].includes(id) ? f.data.audience[k].filter((x) => x !== id) : [...f.data.audience[k], id] });
    const picks = (k: 'services' | 'sectors', l: string, list: Opt[]) => <details open={f.data.audience[k].length > 0}><summary className="min-h-11 cursor-pointer py-2 font-medium text-blue">{l}{f.data.audience[k].length > 0 && `, ${f.data.audience[k].length} chosen`}</summary><div className="flex flex-wrap gap-2 pt-1 pb-2">{list.map((s) => <button key={s.id} type="button" aria-pressed={f.data.audience[k].includes(s.id)} onClick={() => flip(k, s.id)} className={cx('min-h-11 rounded-ctl border-[1.5px] px-3.5 text-left', f.data.audience[k].includes(s.id) ? 'border-navy bg-navy text-white' : 'border-field hover:border-navy')}>{s.name}</button>)}</div></details>;
    const blank = (b: string) => { const t = body.current; const at = t?.selectionStart ?? f.data.body.length; f.setData('body', f.data.body.slice(0, at) + b + f.data.body.slice(t?.selectionEnd ?? at)); setTimeout(() => { t?.focus(); t?.setSelectionRange(at + b.length, at + b.length); }); };
    return (
        <form className="min-w-0 space-y-6" onSubmit={(x) => { x.preventDefault(); f.transform((d) => ({ ...d, subject_b: two ? d.subject_b : null, link: d.link || null, template_id: d.template_id || null, send_at: d.send_at || null })); f.put(`/hq/campaigns/${c.id}`, { preserveScroll: true, onSuccess: () => f.setDefaults() }); }}>
            <section className="panel space-y-4 p-5 sm:p-6"><h2 className="text-xl">Who</h2>
                <div className="grid gap-4 sm:grid-cols-2"><Field label="Name" help="Only your team sees this." required maxLength={120} {...text('name')} /><Select label="What should they do?" help="So everybody knows the aim." value={f.data.goal} onChange={(x) => f.setData('goal', x.target.value)}>{Object.entries(o.goals).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select></div>
                <Select label="Which people?" value={f.data.audience.who} onChange={(x) => f.setData('audience', { ...f.data.audience, who: x.target.value })}>{Object.entries(o.who).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>
                <div>{picks('services', 'Only for some services', o.services)}{picks('sectors', 'Only for some sectors', o.sectors)}</div>
            </section>
            {c.channel === 'email' ? <section className="panel space-y-4 p-5 sm:p-6"><h2 className="text-xl">Message</h2>
                <Field label="Subject" maxLength={120} {...text('subject')} />
                {two ? <Field label="Second subject" help="Half the people get this one. You see which does better." maxLength={120} {...text('subject_b')} /> : <button type="button" className="link min-h-11" onClick={() => setTwo(true)}>Try a second subject</button>}
                <div><label htmlFor="body" className="mb-1 block font-semibold">Text</label><textarea id="body" ref={body} rows={11} maxLength={5000} className="field" value={f.data.body} onChange={(x) => f.setData('body', x.target.value)} /><div className="mt-2 flex flex-wrap items-center gap-2"><span className="text-sm text-muted">Put in:</span>{Object.entries(o.blanks).map(([b, l]) => <button key={b} type="button" onClick={() => blank(b)} className="min-h-10 rounded-ctl border border-field px-3 text-sm hover:border-navy">{l}</button>)}</div>{e.body && <p className="mt-1 font-medium text-red">{e.body}</p>}</div>
                <div className="grid gap-4 sm:grid-cols-2"><Field label="Words on the button" maxLength={60} {...text('button')} /><Select label="Where it goes" value={f.data.link} onChange={(x) => f.setData('link', x.target.value)} error={e.link}><option value="">Choose a page</option>{o.places.map((p) => <option key={p.href} value={p.href}>{p.label}{!p.live && ' (not live yet)'}</option>)}</Select></div>
            </section> : <section className="panel space-y-4 p-5 sm:p-6"><h2 className="text-xl">Message</h2><p className="text-muted">WhatsApp lets a company start a chat only with a message Meta approved. Write it in Meta Business, wait for approval, then refresh here.</p>
                <Select label="Approved template" value={f.data.template_id} onChange={(x) => f.setData('template_id', Number(x.target.value))} error={e.template_id}><option value="">Choose one</option>{o.templates.map((t) => <option key={t.id} value={t.id}>{t.name}, {t.language}</option>)}</Select><Button small kind="line" disabled={!whatsapp} onClick={() => router.post('/hq/campaigns/templates', {}, { preserveScroll: true })}>Refresh from WhatsApp</Button>{!whatsapp && <p className="text-sm text-muted">Connect WhatsApp under Integrations first.</p>}{template && <p className="max-w-md rounded-box bg-green-wash p-4 whitespace-pre-line">{template}</p>}</section>}
            <section className="panel p-5 sm:p-6"><h2 className="mb-4 text-xl">When</h2><Field label="Day and time" optional help="South African time. Leave empty to send soon after approval." type="datetime-local" value={f.data.send_at} onChange={(x) => f.setData('send_at', x.target.value)} error={e.send_at} /></section>
            {f.isDirty && <div className="sticky bottom-0 z-10 -mx-1 flex items-center gap-4 rounded-box border border-line bg-white p-3 shadow-lg"><Button type="submit" busy={f.processing}>Save</Button><span className="text-sm text-muted">Save to see the new count and preview.</span></div>}
            {preview && <section className="panel p-5 sm:p-6"><h2 className="mb-3 text-xl">How it looks</h2><Frame html={preview} /></section>}
        </form>
    );
}

const Frame = ({ html }: { html: string }) => <iframe title="The email" sandbox="" srcDoc={html} className="h-[560px] w-full rounded-ctl border border-line bg-white" />;

function Show({ campaign: c, options: o, preview, template }: Props) {
    const names = (ids: number[], list: Opt[]) => list.filter((x) => ids.includes(x.id)).map((x) => x.name).join(', ');
    return <><dl className="my-4 divide-y divide-line">{([['To', [o.who[c.audience.who], names(c.audience.services, o.services), names(c.audience.sectors, o.sectors)].filter(Boolean).join('. ')], ['Aim', o.goals[c.goal]], ...(c.subject ? [['Subject', c.subject]] : []), ...(c.subject_b ? [['Second subject', c.subject_b]] : [])] as string[][]).map(([k, v]) => <div key={k} className="grid gap-x-4 py-2.5 sm:grid-cols-[150px_1fr]"><dt className="text-muted">{k}</dt><dd>{v}</dd></div>)}</dl>{preview && <Frame html={preview} />}{template && <p className="max-w-md rounded-box bg-green-wash p-4 whitespace-pre-line">{template}</p>}</>;
}

function Report({ r, c, stop }: { r: Results; c: C; stop?: () => void }) {
    const top = Math.max(1, r.steps[0].n);
    return <div className="grid items-start gap-6 xl:grid-cols-[1fr_350px]"><div className="min-w-0 space-y-6">
        {c.status === 'sending' && <p className="flex flex-wrap items-center justify-between gap-4 rounded-ctl bg-blue-wash p-4">{r.waiting === 1 ? 'One message is' : `${r.waiting} messages are`} still on the way.{stop && <Button small kind="line" onClick={stop}>Stop it</Button>}</p>}
        <Brackets><section className="bg-white p-5 sm:p-7"><h2 className="text-xl">From message to money</h2><ol className="mt-5 space-y-4">{r.steps.map((s, n) => <li key={s.label} className="grid grid-cols-[1fr_auto] items-center gap-x-4 gap-y-1.5 sm:grid-cols-[150px_1fr_60px]"><span className="font-medium">{s.label}</span><b className="font-display text-xl sm:order-3 sm:text-right">{s.n}</b><span className="col-span-2 h-3 overflow-hidden rounded-full bg-wash sm:order-2 sm:col-span-1" aria-hidden><span className={cx('block h-full rounded-full', ['bg-blue', 'bg-blue', 'bg-gold', 'bg-gold', 'bg-b-green'][n])} style={{ width: `${s.n ? Math.max(2, Math.min(100, (s.n / top) * 100)) : 0}%` }} /></span></li>)}</ol><div className="mt-6 flex flex-wrap items-baseline justify-between gap-2 border-t border-line pt-4"><span className="font-medium">Received from these clients</span><b className="font-display text-2xl text-green">{money(r.money)}</b></div></section></Brackets>
        {r.versions && <section className="panel p-5 sm:p-6"><h2 className="text-lg">Two subjects</h2><div className="mt-3 grid gap-4 sm:grid-cols-2">{[r.versions.a, r.versions.b].map((v) => <div key={v.subject} className="rounded-ctl bg-wash p-4"><p className="font-medium">“{v.subject}”</p><p className="mt-1">{v.clicked} of {v.sent} clicked{v.sent > 0 && `, ${Math.round((v.clicked / v.sent) * 100)}%`}</p></div>)}</div><p className="mt-3">{r.versions.says}</p></section>}
    </div><div className="space-y-6"><section className="panel p-5 sm:p-6"><h2 className="text-lg">Left out</h2>{r.out.length ? <ul className="mt-1 divide-y divide-line">{r.out.map((o) => <li key={o.why} className="flex justify-between gap-4 py-2.5"><span>{o.why}</span><b>{o.n}</b></li>)}</ul> : <p className="mt-2 text-muted">Nobody.</p>}{c.channel === 'email' && <p className="mt-3 border-t border-line pt-3">{r.stopped === 0 ? 'Nobody asked us to stop after this one.' : `${r.stopped === 1 ? 'One person' : `${r.stopped} people`} asked us to stop after this one.`}</p>}</section>
        <p className="text-sm text-muted">We count what people did in the {r.days} days after they clicked. Other things may have helped too. We do not track who opens an email, because mail programs make that number wrong. {r.money > 0 && `${rand(r.money)} is without VAT and refunds.`}</p></div></div>;
}
