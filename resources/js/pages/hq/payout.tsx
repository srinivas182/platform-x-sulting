import { PageError } from '@/components/earn';
import { Area, Brackets, Button, Dialog, Field, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, dayTime, exact } from '@/lib/shared';
import { Link, router, useForm } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import { tone } from './payouts';

type I = { id: number; name: string; statement: string; gross: number; tax: number; withhold: number; net: number; last4: string; bank: string; lines: number; status: 'waiting' | 'paid' | 'failed'; paidOn: string | null; problem: string | null };
type Props = { payout: { id: number; number: string; status: keyof typeof tone; by: string; approver: string | null; when: string; approvedAt: string | null; fileAt: string | null; reason: string | null }; items: I[]; statuses: Record<string, string>; mine: boolean; may: { prepare: boolean; approve: boolean } };
const today = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Africa/Johannesburg' });

export default function PayoutPage({ payout: p, items, statuses, mine, may }: Props) {
    const [act, setAct] = useState<{ what: 'cancel' | 'all' | 'paid' | 'failed'; item?: I } | null>(null);
    const [got, setGot] = useState(!!p.fileAt);
    const wait = items.filter((i) => i.status === 'waiting');
    const sum = (k: 'gross' | 'tax' | 'net') => items.reduce((a, i) => a + i[k], 0);
    const post = (to: string) => router.post(`/hq/payouts/${p.id}/${to}`, {}, { preserveScroll: true });
    const file = <a href={`/hq/payouts/${p.id}/bank-file`} onClick={() => setTimeout(() => setGot(true), 800)} className={got ? 'btn btn-line' : 'btn btn-main'}><Download size={18} aria-hidden />Download the bank file</a>;
    const step = p.status === 'ready' ? (may.approve && !mine ? { h: 'Is this right?', t: `Check each person and amount. ${p.by} prepared it.`, b: <Button onClick={() => post('approve')}>Approve {exact(sum('net'))}</Button> } : { h: 'It waits for approval', t: mine ? 'You prepared it, so someone else must approve it.' : 'An administrator approves it next.', b: null })
        : p.status === 'approved' ? { h: got ? 'Did the bank pay everyone?' : 'Pay it through your bank', t: got ? 'Mark each person when you see the payment in your bank account.' : 'Download the file, load it at your bank and release it there. Nothing is paid from here.', b: may.prepare && <div className="flex flex-wrap gap-3">{file}{got && <Button onClick={() => setAct({ what: 'all' })}>Everyone is paid</Button>}</div> } : null;
    return (
        <HqLayout title={`Payout ${p.number}`} lead={<><Link href="/hq/payouts" className="link">Payouts</Link>. Prepared by {p.by}, {dayTime(p.when)}{p.approver && `. Approved by ${p.approver}, ${dayTime(p.approvedAt!)}`}</>} action={<Tag tone={tone[p.status]}>{statuses[p.status]}</Tag>}>
            <PageError name="payout" />
            {step && <div className="mb-7"><Brackets><section className="flex flex-wrap items-center justify-between gap-4 bg-white p-5 sm:p-6"><div className="min-w-0 flex-1 basis-64"><h2 className="text-xl">{step.h}</h2><p className="mt-1">{step.t}</p></div>{step.b}</section></Brackets></div>}
            {p.reason && <p className="mb-6 rounded-ctl bg-[#e9eef6] p-4">Cancelled: {p.reason}</p>}
            <ul className="panel divide-y divide-line">{items.map((i) => <li key={i.id} className="flex flex-wrap items-center gap-x-6 gap-y-2 px-5 py-4 sm:px-6"><div className="min-w-0 flex-1 basis-60"><b>{i.name}</b><p className="text-sm text-muted">{i.bank} ending {i.last4}. {i.lines === 1 ? 'One line' : `${i.lines} lines`}, <a className="link" href={`/hq/statements/${i.id}`}>{i.statement}</a></p>{i.tax > 0 && <p className="text-sm">{exact(i.gross)} less {i.withhold}% tax, {exact(i.tax)}</p>}{i.problem && <p className="text-sm font-medium text-red">{i.problem}</p>}</div><b className="font-display text-lg">{exact(i.net)}</b>{p.status === 'approved' && i.status === 'waiting' && may.prepare ? (got && <div className="flex gap-2"><Button small kind="line" onClick={() => setAct({ what: 'paid', item: i })}>Paid<span className="sr-only">: {i.name}</span></Button><Button small kind="line" onClick={() => setAct({ what: 'failed', item: i })}>Failed<span className="sr-only">: {i.name}</span></Button></div>) : i.status !== 'waiting' && <Tag tone={i.status === 'paid' ? 'good' : 'bad'}>{i.status === 'paid' ? `Paid ${day(i.paidOn!)}` : 'Failed'}</Tag>}</li>)}</ul>
            <dl className="mt-5 ml-auto max-w-sm space-y-1.5"><div className="flex justify-between"><dt>Earned</dt><dd>{exact(sum('gross'))}</dd></div>{sum('tax') > 0 && <div className="flex justify-between"><dt>Tax held back</dt><dd>{exact(-sum('tax'))}</dd></div>}<div className="flex justify-between border-t border-line pt-2 text-lg font-semibold"><dt>To pay</dt><dd>{exact(sum('net'))}</dd></div></dl>
            {may.prepare && ['ready', 'approved'].includes(p.status) && !got && <p className="mt-6"><button type="button" className="link min-h-11" onClick={() => setAct({ what: 'cancel' })}>Cancel this payout</button></p>}
            <Dialog open={!!act} onClose={() => setAct(null)} title={act ? { cancel: 'Cancel this payout?', all: wait.length === 1 ? 'Mark this person as paid?' : `Mark all ${wait.length} people as paid?`, paid: `Was ${act.item?.name} paid?`, failed: `What happened with ${act.item?.name}?` }[act.what] : ''}>{act && <Act id={p.id} {...act} done={() => setAct(null)} />}</Dialog>
        </HqLayout>
    );
}

function Act({ id, what, item, done }: { id: number; what: 'cancel' | 'all' | 'paid' | 'failed'; item?: I; done: () => void }) {
    const f = useForm({ on: today(), text: '' });
    const e = f.errors as Record<string, string>;
    const date = what === 'all' || what === 'paid';
    const go = { preserveScroll: true, onSuccess: done };
    return <form className="space-y-5" onSubmit={(x) => { x.preventDefault(); f.transform((d) => (what === 'cancel' ? { reason: d.text } : what === 'all' ? { on: d.on } : what === 'paid' ? { paid: true, on: d.on } : { paid: false, problem: d.text })); if (what === 'cancel') f.post(`/hq/payouts/${id}/cancel`, go); else f.put(what === 'all' ? `/hq/payouts/${id}/paid` : `/hq/payouts/${id}/items/${item?.id}`, go); }}><p>{{ cancel: 'Every amount goes back to the list and can be prepared again.', all: 'This cannot be undone. Each person gets an email and a statement.', paid: 'This cannot be undone. They get an email and a statement.', failed: 'The amount goes back to their balance. They are asked to check their bank details.' }[what]}</p>{date ? <Field label="The day it was paid" type="date" max={today()} value={f.data.on} onChange={(x) => f.setData('on', x.target.value)} error={e.on} /> : <Area autoFocus label={what === 'cancel' ? 'Why?' : 'What did the bank say?'} rows={2} maxLength={300} value={f.data.text} onChange={(x) => f.setData('text', x.target.value)} error={e.reason ?? e.problem} />}{e.payout && <p role="alert" className="font-medium text-red">{e.payout}</p>}<Button type="submit" busy={f.processing} className="w-full">{{ cancel: 'Cancel the payout', all: 'Mark as paid', paid: 'Mark as paid', failed: 'Mark as failed' }[what]}</Button></form>;
}
