import { Area, Brackets, Button, ButtonLink, Dialog, Field, Select, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { amount, type State, stateTone, today } from '@/lib/invoice';
import { day, dayTime, exact, useShared } from '@/lib/shared';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { type I } from './invoices';

type Pay = { id: number; kind: 'payment' | 'refund'; method: string; amount: number; status: 'proof' | 'check' | 'cleared' | 'refused' | 'failed'; reference: string; note: string | null; on: string | null; by: string | null; proof: string | null };
type Props = {
    invoice: I & { token: string; lines: { text: string; qty: number; each: number }[]; net: number; vat: number; vatRate: number; billTo: { name: string; company: string | null; email: string | null } | null; proposal: { id: number; reference: string } | null; received: number; credited: number; reminded: string | null; email: string | null };
    payments: Pay[]; credits: { id: number; number: string; kind: 'credit' | 'writeoff'; amount: number; reason: string; by: string; when: string }[]; states: Record<State, string>; missing: string | null;
};
const said = { proof: ['warn', 'Check this'], check: ['warn', 'Does not match'], cleared: ['good', 'Received'], refused: ['bad', 'Not received'], failed: ['plain', 'Did not go through'] } as const;
type Open = 'issue' | 'delete' | 'pay' | 'refund' | 'credit' | 'writeoff' | Pay | null;

export default function InvoicePage({ invoice: i, payments, credits, states, missing }: Props) {
    const { me } = useShared();
    const errors = usePage().props.errors as Record<string, string>;
    const can = !!me?.can.includes('billing.edit');
    const [open, setOpen] = useState<Open>(null);
    const done = () => setOpen(null);
    const post = (to: string) => router.post(`/hq/invoices/${i.id}/${to}`, {}, { preserveScroll: true, onFinish: done });
    const owing = i.state !== 'draft' && i.balance > 0;
    return (
        <HqLayout title={i.number ?? 'Invoice, not sent yet'} lead={<><Link href="/hq/invoices" className="link">Money</Link>. {i.company ?? i.name}. <Link href={`/hq/leads/${i.leadId}`} className="link">Open the lead</Link>{i.proposal && <>. <Link href={`/hq/proposals/${i.proposal.id}`} className="link">{i.proposal.reference}</Link></>}</>} action={<Tag tone={stateTone[i.state]}>{states[i.state]}</Tag>}>
            <div className="grid items-start gap-6 xl:grid-cols-[1fr_370px]">
                <div className="min-w-0 space-y-6">
                    <section className="panel p-5 sm:p-6"><h2 className="text-xl">{i.label}</h2><p className="text-muted">{i.issued ? `Sent ${day(i.issued)}, due ${day(i.due!)}` : i.on ? `Goes out by itself on ${day(i.on)}` : 'It goes out when you send it'}</p>
                        <ul className="mt-4 divide-y divide-line border-y border-line">{i.lines.map((l, n) => <li key={n} className="flex justify-between gap-5 py-3"><span>{l.text}{l.qty > 1 && ` × ${l.qty}`}</span><b className="whitespace-nowrap">{exact(l.qty * l.each)}</b></li>)}</ul>
                        <dl className="mt-3 ml-auto max-w-sm space-y-1.5">{i.vatRate > 0 && <><Row l="Excluding VAT" v={exact(i.net)} /><Row l={`VAT, ${i.vatRate}%`} v={exact(i.vat)} /></>}<Row l="Total" v={exact(i.total)} bold />{i.received !== 0 && <Row l="Received" v={exact(-i.received)} />}{i.credited > 0 && <Row l="Credited or written off" v={exact(-i.credited)} />}</dl></section>
                    {payments.length > 0 && <section className="panel p-5 sm:p-6"><h2 className="text-xl">Payments</h2><ul className="mt-2 divide-y divide-line">{payments.map((p) => <li key={p.id} className="flex flex-wrap items-center justify-between gap-3 py-4"><span className="min-w-0"><b>{p.kind === 'refund' ? `${exact(p.amount)} returned` : exact(p.amount)}</b>, {p.method.toLowerCase()}{p.on && `, ${day(p.on)}`}<span className="block text-sm break-words text-muted">{p.reference}{p.by && `. Recorded by ${p.by}`}{p.note && `. ${p.note}`}</span>{p.proof && can && <a className="link" href={`/hq/payments/${p.id}/proof`}>Open the proof</a>}</span><span className="flex items-center gap-3"><Tag tone={said[p.status][0]}>{p.kind === 'refund' ? 'Returned' : said[p.status][1]}</Tag>{can && (p.status === 'proof' || p.status === 'check') && <Button small kind="line" onClick={() => setOpen(p)}>Check it</Button>}</span></li>)}</ul></section>}
                    {credits.length > 0 && <section className="panel p-5 sm:p-6"><h2 className="text-xl">Credit notes and write-offs</h2><ul className="mt-2 divide-y divide-line">{credits.map((c) => <li key={c.id} className="py-3"><b>{c.number}</b>, {exact(c.amount)}, {c.kind === 'credit' ? 'credit note' : 'written off'}<span className="block text-sm text-muted">{c.reason}. {c.by}, {dayTime(c.when)}</span></li>)}</ul></section>}
                </div>
                <div className="space-y-6 xl:sticky xl:top-6">
                    <Brackets><section className="bg-white p-5 sm:p-6"><h2 className="text-lg">{i.state === 'draft' ? 'Invoice total' : i.balance < 0 ? 'Paid too much' : 'Still to pay'}</h2><p className="mt-1 font-display text-3xl font-semibold text-navy">{exact(i.state === 'draft' ? i.total : Math.abs(i.balance))}</p>{i.balance < 0 && <p className="mt-2">Return the difference from your bank, then record it here.</p>}
                        {errors.invoice && <p role="alert" className="mt-3 font-medium text-red">{errors.invoice}</p>}
                        <div className="mt-5 grid gap-2.5">
                            {can && i.state === 'draft' && <><Button disabled={!!missing} onClick={() => setOpen('issue')}>Send the invoice</Button><Button kind="line" onClick={() => setOpen('delete')}>Delete it</Button></>}
                            {can && owing && <Button onClick={() => setOpen('pay')}>Record a payment</Button>}
                            {can && i.state === 'overdue' && <Button kind="line" onClick={() => post('remind')}>Send a friendly reminder</Button>}
                            {i.number && <><a className="btn btn-line" href={`/hq/invoices/${i.id}/copy`}>Download as a PDF</a><ButtonLink kind="line" href={`${typeof window === 'undefined' ? '' : window.location.origin}/invoices/${i.token}`}>See what the client sees</ButtonLink></>}
                        </div>
                        {i.reminded && <p className="mt-3 text-sm text-muted">Last reminder: {dayTime(i.reminded)}</p>}
                        {i.state === 'draft' && missing && <p className="mt-3 text-sm text-gold-deep">{missing}</p>}
                        {i.state === 'draft' && !i.email && <p className="mt-3 text-sm text-gold-deep">This client has no email address, so you must send the PDF yourself.</p>}
                    </section></Brackets>
                    {can && i.number && <section className="panel p-5 sm:p-6"><h2 className="text-lg">Put something right</h2><p className="mt-1 text-sm text-muted">A sent invoice never changes. These add a record beside it.</p><div className="mt-3 grid gap-2.5">{i.credited < i.total && <Button small kind="line" onClick={() => setOpen('credit')}>Make a credit note</Button>}{i.received > 0 && <Button small kind="line" onClick={() => setOpen('refund')}>Record money returned</Button>}{owing && <Button small kind="line" onClick={() => setOpen('writeoff')}>Write off what is left</Button>}</div></section>}
                </div>
            </div>
            <Dialog open={open === 'issue'} onClose={done} title="Send this invoice?"><p>{exact(i.total)} to {i.company ?? i.name}. It gets a number now and can no longer be changed.</p><div className="mt-5 flex gap-3"><Button onClick={() => post('issue')}>Send it</Button><Button kind="line" onClick={done}>Not yet</Button></div></Dialog>
            <Dialog open={open === 'delete'} onClose={done} title="Delete this unsent invoice?"><p>The client has not seen it. This cannot be undone.</p><div className="mt-5 flex gap-3"><Button kind="risk" onClick={() => router.delete(`/hq/invoices/${i.id}`)}>Delete it</Button><Button kind="line" onClick={done}>Keep it</Button></div></Dialog>
            <Dialog open={open === 'pay'} onClose={done} title="Record a payment"><Received to={`/hq/invoices/${i.id}/pay`} start={i.balance} done={done} /></Dialog>
            <Dialog open={open === 'refund'} onClose={done} title="Record money returned"><Returned id={i.id} most={i.received} done={done} /></Dialog>
            <Dialog open={open === 'credit' || open === 'writeoff'} onClose={done} title={open === 'credit' ? 'Make a credit note' : 'Write off what is left'}>{(open === 'credit' || open === 'writeoff') && <Credit id={i.id} kind={open} most={open === 'credit' ? i.total - i.credited : i.balance} done={done} />}</Dialog>
            <Dialog open={typeof open === 'object' && open !== null} onClose={done} title="Is this money in the bank?">{typeof open === 'object' && open && <Proof p={open} done={done} />}</Dialog>
        </HqLayout>
    );
}

const Row = ({ l, v, bold }: { l: string; v: string; bold?: boolean }) => <div className={bold ? 'flex justify-between gap-4 border-t-2 border-navy pt-2 text-lg font-semibold' : 'flex justify-between gap-4'}><dt>{l}</dt><dd>{v}</dd></div>;

function Received({ to, start, done }: { to: string; start: number; done: () => void }) {
    const f = useForm({ amount: start.toFixed(2), on: today(), method: 'bank', note: '' });
    return <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post(to, { preserveScroll: true, onSuccess: done }); }}><Field autoFocus label="Amount" required before="R" inputMode="decimal" value={f.data.amount} onChange={(e) => f.setData('amount', amount(e.target.value))} error={f.errors.amount} /><Field label="Day the money arrived" required type="date" max={today()} value={f.data.on} onChange={(e) => f.setData('on', e.target.value)} error={f.errors.on} /><Select label="How" value={f.data.method} onChange={(e) => f.setData('method', e.target.value)}><option value="bank">Bank transfer</option><option value="other">Another way</option></Select><Field label="Note" optional maxLength={300} value={f.data.note} onChange={(e) => f.setData('note', e.target.value)} error={f.errors.note} /><Button type="submit" busy={f.processing} className="w-full">Record the payment</Button><p className="text-sm text-muted">The client gets a receipt by email.</p></form>;
}

function Returned({ id, most, done }: { id: number; most: number; done: () => void }) {
    const f = useForm({ amount: '', on: today(), method: 'bank', reason: '' });
    return <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post(`/hq/invoices/${id}/refund`, { preserveScroll: true, onSuccess: done }); }}><p>Return the money from your bank or from Paystack first. This only records it.</p><Field label="Amount returned" help={`At most ${exact(most)}`} required before="R" inputMode="decimal" value={f.data.amount} onChange={(e) => f.setData('amount', amount(e.target.value))} error={f.errors.amount} /><Field label="Day you sent it back" required type="date" max={today()} value={f.data.on} onChange={(e) => f.setData('on', e.target.value)} error={f.errors.on} /><Select label="How" value={f.data.method} onChange={(e) => f.setData('method', e.target.value)}><option value="bank">Bank transfer</option><option value="card">Through Paystack</option><option value="other">Another way</option></Select><Area label="Why?" required rows={2} maxLength={300} value={f.data.reason} onChange={(e) => f.setData('reason', e.target.value)} error={f.errors.reason} /><Button type="submit" busy={f.processing} className="w-full">Record it</Button></form>;
}

function Credit({ id, kind, most, done }: { id: number; kind: 'credit' | 'writeoff'; most: number; done: () => void }) {
    const f = useForm({ kind, amount: most.toFixed(2), reason: '' });
    return <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post(`/hq/invoices/${id}/credit`, { preserveScroll: true, onSuccess: done }); }}><p>{kind === 'credit' ? 'Use this when the invoice was wrong or you agreed to charge less.' : 'Use this only when you no longer expect the money.'}</p><Field label="Amount, including VAT" help={`At most ${exact(most)}`} required before="R" inputMode="decimal" value={f.data.amount} onChange={(e) => f.setData('amount', amount(e.target.value))} error={f.errors.amount} /><Area label="Why?" required rows={2} maxLength={300} value={f.data.reason} onChange={(e) => f.setData('reason', e.target.value)} error={f.errors.reason} /><Button type="submit" busy={f.processing} className="w-full">{kind === 'credit' ? 'Make the credit note' : 'Write it off'}</Button></form>;
}

function Proof({ p, done }: { p: Pay; done: () => void }) {
    const f = useForm({ amount: p.amount.toFixed(2), on: today(), note: '' });
    const go = (yes: boolean) => { f.transform((d) => ({ ...d, yes })); f.put(`/hq/payments/${p.id}`, { preserveScroll: true, onSuccess: done }); };
    return <div className="space-y-5"><p>Look at your bank statement, not only at the proof. A proof can be changed.</p>{p.proof && <p><a className="link" href={`/hq/payments/${p.id}/proof`}>Open the proof</a></p>}<Field label="Amount in the bank" before="R" inputMode="decimal" value={f.data.amount} onChange={(e) => f.setData('amount', amount(e.target.value))} error={f.errors.amount} /><Field label="Day the money arrived" type="date" max={today()} value={f.data.on} onChange={(e) => f.setData('on', e.target.value)} error={f.errors.on} /><Area label="Note to the client" help="Needed only if the money is not there." optional rows={2} maxLength={300} value={f.data.note} onChange={(e) => f.setData('note', e.target.value)} error={f.errors.note} /><div className="flex flex-wrap gap-3"><Button busy={f.processing} onClick={() => go(true)}>Yes, it is there</Button><Button kind="line" busy={f.processing} onClick={() => go(false)}>No, not received</Button></div></div>;
}
