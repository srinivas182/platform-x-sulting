import { Brackets, Button, Dialog, Field, Tag } from '@/components/ui';
import SiteLayout from '@/layouts/site';
import { amount, type State, stateTone } from '@/lib/invoice';
import { day, exact } from '@/lib/shared';
import { router, useForm, usePage } from '@inertiajs/react';
import { Check, Copy, Download } from 'lucide-react';
import { useState } from 'react';

type Props = {
    invoice: { token: string; number: string; state: State; label: string; lines: { text: string; qty: number; each: number }[]; net: number; vat: number; vatRate: number; total: number; received: number; credited: number; balance: number; issued: string; due: string; seller: { legal: string; bank: string; email: string }; billTo: { name: string; company: string | null } };
    checking: boolean; online: boolean; refused: string | null;
};
const word: Record<State, string> = { draft: 'Draft', issued: 'To be paid', part: 'Part paid', paid: 'Paid', overdue: 'Overdue', cancelled: 'Cancelled', refunded: 'Refunded' };

export default function ClientInvoice({ invoice: i, checking, online, refused }: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    const [proof, setProof] = useState(false);
    const [busy, setBusy] = useState(false);
    const [copied, setCopied] = useState(false);
    const owing = i.balance > 0 && ['issued', 'part', 'overdue'].includes(i.state);
    return (
        <SiteLayout quiet>
            <section className="on-dark bg-navy px-4 py-10 sm:px-6 sm:py-16"><div className="mx-auto max-w-2xl"><Brackets><div className="bg-white p-5 text-ink sm:p-9">
                <div className="flex flex-wrap items-start justify-between gap-3"><h1 className="text-3xl">Invoice {i.number}</h1><Tag tone={stateTone[i.state]}>{word[i.state]}</Tag></div>
                <p className="mt-1 text-muted">For {i.billTo.company ?? i.billTo.name}. Sent {day(i.issued)}</p>
                {owing ? <p className="mt-6"><span className="block">{i.state === 'overdue' ? `Was due ${day(i.due)}` : `Due ${day(i.due)}`}</span><b className="font-display text-4xl font-semibold text-navy">{exact(i.balance)}</b></p> : i.state === 'paid' ? <p className="mt-6 flex items-center gap-3 text-xl"><Check className="text-green" size={28} aria-hidden />Fully paid. Thank you.</p> : <p className="mt-6 text-xl">There is nothing to pay.</p>}
                {checking && <p role="status" className="mt-5 rounded-ctl bg-blue-wash p-4">We have your payment details and are checking them against our bank account.</p>}
                {!checking && owing && refused && <p className="mt-5 rounded-ctl bg-gold-wash p-4 text-gold-deep"><b>We could not find your last payment.</b> {refused}</p>}
                {owing && checking && <button type="button" className="link mt-3 min-h-11" onClick={() => setProof(true)}>Send another proof</button>}
                {owing && !checking && <><div className="mt-6 flex flex-wrap gap-3">{online && <Button busy={busy} onClick={() => router.post(`/invoices/${i.token}/pay`, {}, { preserveScroll: true, onStart: () => setBusy(true), onError: () => setBusy(false) })}>Pay online</Button>}<Button kind={online ? 'line' : 'main'} onClick={() => setProof(true)}>I paid by bank transfer</Button></div>{errors.pay && <p role="alert" className="mt-3 font-medium text-red">{errors.pay}</p>}{online && <p className="mt-3 text-sm text-muted">You pay on Paystack’s secure page. We never see your card details.</p>}</>}
                <dl className="mt-7 divide-y divide-line border-y border-line">{i.lines.map((l, n) => <Row key={n} l={l.text} v={exact(l.qty * l.each)} />)}{i.vatRate > 0 && <Row l={`VAT, ${i.vatRate}%`} v={exact(i.vat)} />}<Row l="Total" v={exact(i.total)} bold />{i.received > 0 && <Row l="Received, thank you" v={exact(-i.received)} />}{i.credited > 0 && <Row l="Credited" v={exact(-i.credited)} />}</dl>
                <a className="link mt-4 inline-flex min-h-11 items-center gap-2" href={`/invoices/${i.token}/copy.pdf`}><Download size={18} aria-hidden />Download as a PDF</a>
            </div></Brackets></div></section>
            {owing && <section className="mx-auto max-w-2xl px-4 py-10 sm:px-6"><h2 className="text-2xl">Pay by bank transfer</h2><p className="mt-3 text-lg whitespace-pre-line">{i.seller.bank}</p><div className="mt-4 flex flex-wrap items-center gap-3"><span className="text-lg">Reference: <b>{i.number}</b></span><Button small kind="line" onClick={() => navigator.clipboard.writeText(i.number).then(() => setCopied(true))}><Copy size={17} aria-hidden />{copied ? 'Copied' : 'Copy'}</Button></div><p className="mt-5 border-l-4 border-gold bg-wash p-4">Our bank details do not change by email. If a message says they have, phone us on a number you already know before you pay.</p><p className="mt-4">Something wrong? Write to <a className="link" href={`mailto:${i.seller.email}`}>{i.seller.email}</a></p></section>}
            <Dialog open={proof} onClose={() => setProof(false)} title="Tell us you have paid"><Proof token={i.token} start={i.balance} done={() => setProof(false)} /></Dialog>
        </SiteLayout>
    );
}

const Row = ({ l, v, bold }: { l: string; v: string; bold?: boolean }) => <div className={bold ? 'flex justify-between gap-5 py-3 text-lg font-semibold' : 'flex justify-between gap-5 py-3'}><dt>{l}</dt><dd className="whitespace-nowrap">{v}</dd></div>;

function Proof({ token, start, done }: { token: string; start: number; done: () => void }) {
    const f = useForm<{ file: File | null; amount: string }>({ file: null, amount: start.toFixed(2) });
    return <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post(`/invoices/${token}/proof`, { preserveScroll: true, forceFormData: true, onSuccess: done }); }}><Field label="Amount you paid" required before="R" inputMode="decimal" value={f.data.amount} onChange={(e) => f.setData('amount', amount(e.target.value))} error={f.errors.amount} /><Field label="Proof of payment" help="A PDF or a photo, up to 8 MB." required type="file" accept=".pdf,.jpg,.jpeg,.png" onChange={(e) => f.setData('file', e.target.files?.[0] ?? null)} error={f.errors.file} /><Button type="submit" busy={f.processing} className="w-full">Send the proof</Button></form>;
}
