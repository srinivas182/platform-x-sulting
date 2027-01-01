import { Send } from '@/components/upload';
import { Area, Brackets, Button, ButtonLink, cx, Dialog, Empty, Tag } from '@/components/ui';
import { type Item, type Message, type Paper, perYear, Stages, Tabs, Thread, type Value, ValueFacts, ValueSums, valueTone, type Work } from '@/components/work';
import PortalLayout from '@/layouts/portal';
import { type State, stateTone } from '@/lib/invoice';
import { day, exact, money, useShared } from '@/lib/shared';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, Download } from 'lucide-react';
import { type ReactNode, useState } from 'react';

type Props = {
    work: Work & { main: boolean; story: string | null; askStory: boolean }; team: { name: string; job: string | null }[]; items: Item[]; papers: Paper[]; values: Value[]; messages: Message[]; feedback: { id: number; ask: string }[];
    invoices: { number: string; token: string; label: string; total: number; balance: number; state: State; due: string | null }[] | null; proposal: string | null; mayShare: boolean; preview: boolean; stages: Record<string, string>; means: Record<string, string>; valueStates: Record<string, string>; tab: string;
};
const bill: Record<State, string> = { draft: 'Draft', issued: 'To be paid', part: 'Part paid', paid: 'Paid', overdue: 'Overdue', cancelled: 'Cancelled', refunded: 'Refunded' };

export default function ClientWork({ work: w, team, items, papers, values, messages, feedback, invoices, proposal, mayShare, preview, stages, means, valueStates, tab }: Props) {
    const { me } = useShared();
    const errors = usePage().props.errors as Record<string, string>;
    const base = preview ? `/hq/engagements/${w.id}/client-view` : `/portal/${w.id}`;
    const off = preview;
    const keys = Object.keys(stages);
    const approvals = items.filter((i) => i.kind === 'approval' && i.status === 'open' && keys.indexOf(i.stage) <= keys.indexOf(w.stage));
    const mine = items.filter((i) => i.forMe && i.kind !== 'approval' && i.status === 'open');
    const decide = values.filter((v) => v.status === 'found' || v.status === 'result');
    const owing = (invoices ?? []).filter((i) => i.balance > 0);
    const waiting = (w.main ? approvals.length + decide.length + feedback.length + (w.askStory ? 1 : 0) : 0) + mine.length + owing.length;
    const plan = items.filter((i) => !['risk', 'issue'].includes(i.kind));
    const risks = items.filter((i) => ['risk', 'issue'].includes(i.kind) && i.status === 'open');
    const now = preview ? 'now' : tab;
    return (
        <PortalLayout title={w.title} lead={w.owner ? `Led by ${w.owner}${w.due && !w.closed ? `. We aim to finish by ${day(w.due)}` : ''}` : 'We are choosing who leads your work'} head={<Stages stages={stages} now={w.stage} dark />} preview={preview ? w.id : undefined}>
            {!preview && <Tabs base={base} now={now} tabs={[['now', 'Now', waiting], ['plan', 'Plan'], ['value', 'Value'], ['papers', 'Documents'], ...(invoices ? [['money', 'Invoices'] as [string, string]] : []), ['messages', 'Messages']]} />}
            {(errors.value || errors.answer) && <p role="alert" className="mb-5 rounded-ctl bg-red-wash p-4 font-medium text-red">{errors.value ?? errors.answer}</p>}
            {now === 'now' && <div className="grid items-start gap-7 lg:grid-cols-[1fr_300px]">
                <div className="min-w-0 space-y-7">
                    <Brackets><section className="bg-white p-5 sm:p-7"><h2 className="text-lg text-muted">{w.closed ? 'This work is finished' : 'What happens next'}</h2><p className="mt-1 font-display text-2xl font-semibold text-navy">{w.closed ? 'Thank you for working with us.' : w.next ?? means[w.stage]}</p>{w.nextOn && <p className="mt-1">{day(w.nextOn)}</p>}<p className="mt-3 text-muted">{stages[w.stage]}: {means[w.stage]}</p></section></Brackets>
                    {waiting > 0 && <section><h2 className="mb-3 text-xl">Waiting for you</h2><ul className="space-y-4">
                        {w.main && approvals.map((i, n) => <Card key={`a${i.id}`} title={i.title} tag="Your approval">{i.body && <p className="whitespace-pre-line">{i.body}</p>}{!off && <Answer yes="Approve" no="Ask for a change" ask="What should change?" first={n === 0} send={(yes, answer) => router.post(`/portal/${w.id}/items/${i.id}`, { yes, answer }, { preserveScroll: true })} />}</Card>)}
                        {w.main && decide.map((v, n) => <Decide key={`v${v.id}`} v={v} base={off ? `/hq/engagements/${w.id}` : `/portal/${w.id}`} off={off} first={n === 0 && !approvals.length} />)}
                        {mine.map((i) => <Card key={`t${i.id}`} title={i.title} tag={i.late ? 'Late' : i.due ? `By ${day(i.due)}` : 'To do'} bad={i.late}>{i.body && <p className="whitespace-pre-line">{i.body}</p>}{!off && <Button small kind="line" className="mt-3" onClick={() => router.post(`/portal/${w.id}/items/${i.id}`, { yes: true }, { preserveScroll: true })}><Check size={17} aria-hidden />I have done this</Button>}</Card>)}
                        {owing.map((i) => <Card key={i.token} title={`${i.number}: ${exact(i.balance)} to pay`} tag={i.state === 'overdue' ? 'Overdue' : `Due ${day(i.due!)}`} bad={i.state === 'overdue'}><p>{i.label}</p>{!off && <ButtonLink small kind="line" className="mt-3" href={`/invoices/${i.token}`}>See and pay</ButtonLink>}</Card>)}
                        {w.main && feedback.map((x) => <Card key={`f${x.id}`} title={x.ask} tag="One minute">{!off && <Rate id={w.id} f={x.id} />}</Card>)}
                        {w.askStory && <Card title="May we write about this work?" tag="Your choice"><p>A short story about your result would help others. You approve every word first, and you can stay unnamed. Saying no changes nothing between us.</p>{!off && <div className="mt-4 flex flex-wrap gap-3"><Button small kind="line" onClick={() => router.post(`/portal/${w.id}/story`, { yes: true }, { preserveScroll: true })}>Yes, show me a draft</Button><Button small kind="line" onClick={() => router.post(`/portal/${w.id}/story`, { yes: false }, { preserveScroll: true })}>No, thank you</Button></div>}</Card>}
                    </ul></section>}
                    {waiting === 0 && !w.closed && <p className="flex items-center gap-3 rounded-box bg-green-wash p-4 text-green"><Check aria-hidden />Nothing is waiting for you. We will email you when something is.</p>}
                    {mayShare && !owing.length && <section className="panel p-5 sm:p-6"><h2 className="text-lg">Know someone we could help too?</h2><p className="mt-1 mb-3">Send them a free check. They decide for themselves.</p><ButtonLink small kind="line" href="/portal/share">Choose a card</ButtonLink></section>}
                    {values.length > 0 && <section><h2 className="mb-3 text-xl">Value so far</h2><ValueSums values={values} /></section>}
                </div>
                <aside className="space-y-6">{team.length > 0 && <section className="panel p-5"><h2 className="text-lg">Your team</h2><ul className="mt-3 space-y-3">{team.map((t) => <li key={t.name}><b>{t.name}</b>{t.job && <span className="block text-sm text-muted">{t.job}</span>}</li>)}</ul></section>}{papers.length > 0 && <section className="panel p-5"><h2 className="text-lg">Newest documents</h2><ul className="mt-3 space-y-2.5">{papers.slice(0, 3).map((p) => <li key={p.id}>{off ? p.title : <Link className="link" href={`${base}?tab=papers`}>{p.title}</Link>}<span className="block text-sm text-muted">{day(p.when)}</span></li>)}</ul></section>}{!preview && me && !me.twoStep && <section className="panel p-5"><h2 className="text-lg">Protect your numbers</h2><p className="mt-1 mb-3">Add a code from your phone when you sign in.</p><Link className="link" href="/two-step">Turn on two-step sign-in</Link></section>}</aside>
            </div>}
            {now === 'plan' && <div className="space-y-7">{plan.length ? keys.filter((k) => plan.some((i) => i.stage === k)).map((k) => <section key={k} className="panel p-5 sm:p-6"><h2 className="text-lg">{stages[k]}</h2><ul className="mt-2 divide-y divide-line">{plan.filter((i) => i.stage === k).map((i) => <li key={i.id} className="flex items-start gap-3 py-3"><Dot on={i.status === 'done'} /><span className="min-w-0 flex-1"><span className={cx(i.kind === 'milestone' && 'font-semibold')}>{i.kind === 'approval' ? `Your approval: ${i.title}` : i.title}</span>{(i.by || i.due || i.answer) && <span className="block text-sm text-muted">{i.status === 'done' && i.done ? `Done ${day(i.done)}${i.kind === 'approval' && i.by ? ` by ${i.by}` : ''}` : i.status === 'refused' ? `Changes asked by ${i.by}` : i.due ? `By ${day(i.due)}` : ''}{i.answer && `. ${i.answer}`}</span>}</span></li>)}</ul></section>) : <Empty title="The plan is on its way">We will share it after our first meeting.</Empty>}{risks.length > 0 && <section className="panel p-5 sm:p-6"><h2 className="text-lg">What could get in the way</h2><ul className="mt-2 divide-y divide-line">{risks.map((i) => <li key={i.id} className="py-3"><b>{i.title}</b>{i.body && <p>{i.body}</p>}</li>)}</ul></section>}</div>}
            {now === 'value' && <div className="space-y-6">{values.length ? <><ValueSums values={values} /><ul className="space-y-4">{values.map((v) => w.main && !off && (v.status === 'found' || v.status === 'result') ? <Decide key={v.id} v={v} base={`/portal/${w.id}`} first={v === decide[0]} /> : <li key={v.id} className="panel p-5 sm:p-6"><div className="flex flex-wrap items-start justify-between gap-3"><h3 className="text-lg">{v.title}</h3><Tag tone={valueTone[v.status]}>{v.status === 'found' ? 'Waiting for your main contact' : valueStates[v.status]}</Tag></div><p className="font-display text-xl font-semibold text-navy">{money(v.status === 'realised' ? v.result ?? 0 : v.found)}{perYear(v)}</p><ValueFacts v={v} file={`/portal/${w.id}/values/${v.id}/proof`} /></li>)}</ul><p className="text-sm text-muted">Found is our estimate. Approved is what you chose to go after. Realised counts only after you confirm it.</p></> : <Empty title="No value recorded yet">When we find money for you, it appears here with the facts behind it. You decide what goes ahead.</Empty>}</div>}
            {now === 'papers' && <div><div className="mb-5"><Send to={`/portal/${w.id}/papers`} /></div>{papers.length ? <ul className="space-y-4">{papers.map((p) => <li key={p.id} className="panel p-5 sm:p-6"><div className="flex flex-wrap items-start justify-between gap-3"><h2 className="text-lg">{p.title}</h2>{p.finding && <Tag tone="good">Checked by a second person</Tag>}</div>{p.body && <p className="mt-2 whitespace-pre-line">{p.body}</p>}<p className="mt-2 text-sm text-muted">{p.side === 'client' ? `Sent by ${p.by}` : `From ${p.by}`}, {day(p.when)}{p.finding && p.reviewer && `. Reviewed by ${p.reviewer}`}</p>{p.file && <a className="link mt-1 inline-flex min-h-11 items-center gap-2 break-all" href={`/portal/${w.id}/papers/${p.id}`}><Download size={18} className="shrink-0" aria-hidden />{p.file}</a>}</li>)}</ul> : <Empty title="No documents yet">Reports and findings appear here. You can send us files too.</Empty>}</div>}
            {now === 'money' && invoices && <div className="space-y-5">{proposal && <p><a className="link" href={`/proposals/${proposal}`}>Open your signed agreement</a></p>}{invoices.length ? <ul className="panel divide-y divide-line">{invoices.map((i) => <li key={i.token}><a href={`/invoices/${i.token}`} className="group flex flex-wrap items-center justify-between gap-x-6 gap-y-2 px-5 py-4 hover:bg-wash sm:px-6"><span><b className="text-navy group-hover:underline">{i.number}</b><span className="block text-sm text-muted">{i.label}</span></span><span className="flex items-center gap-4"><b>{exact(i.total)}</b><Tag tone={stateTone[i.state]}>{bill[i.state]}</Tag></span></a></li>)}</ul> : <Empty title="No invoices yet">They appear here and arrive by email.</Empty>}</div>}
            {now === 'messages' && <Thread messages={messages} to={`/portal/${w.id}/messages`} empty="Ask us anything about your work. Everyone on your side and ours can read it." />}
        </PortalLayout>
    );
}

const Dot = ({ on }: { on: boolean }) => <span className={cx('mt-0.5 grid size-6 shrink-0 place-items-center rounded-full border-2', on ? 'border-b-green bg-b-green text-white' : 'border-field bg-white')}>{on && <Check size={15} aria-hidden />}<span className="sr-only">{on ? 'Finished' : 'Not finished'}</span></span>;

function Card({ title, tag, bad, children }: { title: string; tag: string; bad?: boolean; children?: ReactNode }) {
    return <li className="panel p-5 sm:p-6"><div className="mb-2 flex flex-wrap items-start justify-between gap-3"><h3 className="min-w-0 flex-1 basis-52 text-lg">{title}</h3><Tag tone={bad ? 'bad' : 'warn'}>{tag}</Tag></div>{children}</li>;
}

function Answer({ yes, no, ask, send, first }: { yes: string; no: string; ask: string; first?: boolean; send: (yes: boolean, note: string) => void }) {
    const [open, setOpen] = useState(false);
    const [note, setNote] = useState('');
    return <><div className="mt-4 flex flex-wrap gap-3"><Button small kind={first ? 'main' : 'line'} onClick={() => send(true, '')}>{yes}</Button><Button small kind="line" onClick={() => setOpen(true)}>{no}</Button></div><Dialog open={open} onClose={() => setOpen(false)} title={no}><form className="space-y-5" onSubmit={(e) => { e.preventDefault(); setOpen(false); send(false, note); }}><Area autoFocus label={ask} required rows={3} maxLength={300} value={note} onChange={(e) => setNote(e.target.value)} /><Button type="submit" className="w-full" disabled={!note.trim()}>Send</Button></form></Dialog></>;
}

function Decide({ v, base, off, first }: { v: Value; base: string; off?: boolean; first?: boolean }) {
    const result = v.status === 'result';
    const sum = result ? v.result ?? 0 : v.found;
    const go = (step: string, note: string) => router.post(`${base}/values/${v.id}`, { step, note, amount: Math.round(sum * 100) }, { preserveScroll: true });
    return <Card title={v.title} tag={result ? 'Is this right?' : 'Shall we go after it?'}><p className="font-display text-2xl font-semibold text-navy">{money(sum)}{perYear(v)}<span className="ml-2 font-sans text-base font-normal text-muted">{v.kind.toLowerCase()}</span></p><ValueFacts v={v} file={`${base}/values/${v.id}/proof`} />{!off && <Answer yes={result ? `Confirm ${money(sum)}` : 'Yes, go ahead'} no={result ? 'This is not right' : 'No, leave it'} ask={result ? 'What is not right?' : 'Why not?'} first={first} send={(yes, note) => go(result ? (yes ? 'confirm' : 'query') : yes ? 'approve' : 'reject', note)} />}{result && <p className="mt-3 text-sm text-muted">Confirm only what you can see in your own numbers. It cannot be changed afterwards.</p>}</Card>;
}

function Rate({ id, f: fid }: { id: number; f: number }) {
    const f = useForm<{ score: number | null; words: string }>({ score: null, words: '' });
    const names = ['Very poor', 'Poor', 'Fine', 'Good', 'Excellent'];
    return <form className="mt-3 space-y-4" onSubmit={(e) => { e.preventDefault(); f.post(`/portal/${id}/feedback/${fid}`, { preserveScroll: true }); }}><fieldset><legend className="sr-only">Choose one</legend><div className="flex flex-wrap gap-2">{names.map((n, k) => <label key={n} className={cx('flex min-h-11 cursor-pointer items-center rounded-ctl border-[1.5px] px-4 font-medium has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-blue', f.data.score === k + 1 ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}><input type="radio" name={`s${fid}`} className="sr-only" checked={f.data.score === k + 1} onChange={() => f.setData('score', k + 1)} />{n}</label>)}</div>{f.errors.score && <p className="mt-1 font-medium text-red">{f.errors.score}</p>}</fieldset>{f.data.score && <><Area label={f.data.score <= 3 ? 'What should we do better?' : 'What worked well?'} optional rows={2} maxLength={1000} value={f.data.words} onChange={(e) => f.setData('words', e.target.value)} /><Button small kind="line" type="submit" busy={f.processing}>Send</Button></>}</form>;
}
