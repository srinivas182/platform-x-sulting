import { Amounts, type Note, Notes, Status } from '@/components/earn';
import { Brackets, Button, ButtonLink, Dialog, Empty, Field, Select, Tag, Tick } from '@/components/ui';
import PortalLayout from '@/layouts/portal';
import { day, exact, money } from '@/lib/shared';
import { Link, useForm } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';

type L = { id: number; reference: string; role: 'affiliate' | 'agent'; kind: 'earn' | 'reverse'; amount: number; formula: string; on: string; status: 'waiting' | 'ready' | 'approved' | 'paid' | 'cancelled'; from: string; stop: string | null; ask: number | null; paidOn: string | null; statement: number | null; notes: Note[] };
type Payee = { kind: 'person' | 'company'; name: string; bank: string; last4: string; status: 'new' | 'ok' | 'refused'; note: string | null };
type Props = { sums: { waiting: number; approved: number; paid: number }; lines: L[]; statements: { id: number; number: string; on: string; net: number }[]; minimum: number; qualifies: boolean; payee: Payee | null; types: string[]; twoStep: boolean; agent: boolean };
const names = { waiting: 'Waiting', ready: 'Being checked', approved: 'Approved', paid: 'Paid', cancelled: 'Cancelled' };

export default function Earnings({ sums, lines, statements, minimum, qualifies, payee, types, twoStep, agent }: Props) {
    const [bank, setBank] = useState(false);
    const next = payee?.status === 'refused' ? { title: 'Please correct your bank details', text: payee.note, button: 'Correct my bank details' } : !payee && qualifies ? { title: 'You can be paid', text: `You have ${money(sums.approved)} approved. Tell us where to pay it.`, button: 'Add my bank details' } : null;
    return (
        <PortalLayout title="Your earnings" lead={<Link className="underline underline-offset-2" href={agent ? '/portal/agent' : '/portal/share?tab=earn'}>{agent ? 'Back to my leads' : 'Back to Share and Earn'}</Link>}>
            {next && <div className="mb-7"><Brackets><section className="flex flex-wrap items-center justify-between gap-5 bg-white p-5 sm:p-7"><div className="min-w-0 flex-1 basis-64"><h2 className="text-2xl">{next.title}</h2><p className="mt-1">{next.text}</p></div>{twoStep ? <Button onClick={() => setBank(true)}>{next.button}</Button> : <div className="basis-64"><p className="mb-3">First turn on two-step sign-in. It keeps your money safe.</p><ButtonLink href="/two-step">Turn on two-step sign-in</ButtonLink></div>}</section></Brackets></div>}
            <Amounts items={[['Waiting', sums.waiting, 'We check each one'], ['Approved', sums.approved, sums.approved > 0 && sums.approved < minimum ? `We pay from ${money(minimum)}` : sums.approved < 0 ? 'Comes off what you earn next' : undefined], ['Paid to date', sums.paid, 'Before any tax held back']]} />
            <section className="mt-8" aria-labelledby="lines"><h2 id="lines" className="mb-4 text-xl">Every line</h2>
                {lines.length ? <ul className="panel divide-y divide-line">{lines.map((l) => <li key={l.id} className="px-5 py-4 sm:px-6"><div className="flex flex-wrap items-start justify-between gap-x-5 gap-y-1"><div className="min-w-0 flex-1 basis-56"><p><b>{l.reference}</b><span className="text-muted">, {day(l.on)}</span></p><p>{l.formula}</p></div><div className="flex items-center gap-3 sm:block sm:text-right"><b className="font-display text-lg">{exact(l.amount)}</b><div className="sm:mt-1"><Status s={l.status} names={names} /></div></div></div>
                    <p className="mt-1 text-sm text-muted">{l.status === 'waiting' ? `Can be approved from ${day(l.from)}, in case the client asks for money back.` : l.status === 'ready' ? 'Our finance team looks at it next.' : l.status === 'approved' ? (l.kind === 'reverse' ? 'The client got money back after we paid you, so this comes off your next payment.' : 'It goes into the next payout.') : l.status === 'paid' && l.paidOn ? `Paid on ${day(l.paidOn)}.` : ''}</p>
                    {l.ask ? <p className="mt-2 rounded-ctl bg-gold-wash p-3 text-gold-deep">We cannot pay this yet. <Link className="font-semibold underline underline-offset-2" href="/portal/share?tab=referrals">Answer two short questions</Link></p> : l.stop && <p className="mt-2 rounded-ctl bg-gold-wash p-3 text-gold-deep">{l.stop}</p>}
                    <Notes notes={l.notes} to={`/portal/earnings/${l.id}`} asker="person" /></li>)}</ul> : <Empty title="Nothing yet">A click, a check or a meeting does not earn. When a client you brought pays us, the amount shows here with the full sum.</Empty>}</section>
            <div className="mt-8 grid items-start gap-6 md:grid-cols-2">
                <section className="panel p-5 sm:p-6"><h2 className="text-lg">Statements</h2>{statements.length ? <ul className="mt-2 divide-y divide-line">{statements.map((s) => <li key={s.id}><a href={`/portal/statements/${s.id}`} className="flex min-h-12 items-center gap-3 py-2 hover:underline"><Download size={18} aria-hidden /><span className="flex-1">{s.number}, {day(s.on)}</span><b>{money(s.net)}</b></a></li>)}</ul> : <p className="mt-2 text-muted">You get one for every payment. Keep them for your tax return.</p>}</section>
                <section className="panel p-5 sm:p-6"><h2 className="text-lg">Where we pay you</h2>{payee ? <><p className="mt-2">{payee.name}<br />{payee.bank}, account ending {payee.last4}</p><div className="mt-2"><Tag tone={payee.status === 'ok' ? 'good' : 'warn'}>{{ ok: 'Checked', new: 'We are checking it', refused: 'Not accepted' }[payee.status]}</Tag></div>{payee.status !== 'refused' && <Button small kind="line" className="mt-4" disabled={!twoStep} onClick={() => setBank(true)}>Change</Button>}</> : <p className="mt-2 text-muted">{qualifies ? 'We need this before we can pay you.' : `We ask for this once ${money(minimum)} is approved, and not before.`}</p>}</section>
            </div>
            <Dialog open={bank} onClose={() => setBank(false)} title={payee ? 'Change where we pay you' : 'Where should we pay you?'}><Bank types={types} payee={payee} done={() => setBank(false)} /></Dialog>
        </PortalLayout>
    );
}

function Bank({ types, payee, done }: { types: string[]; payee: Payee | null; done: () => void }) {
    const f = useForm({ kind: payee?.kind ?? 'person', legal_name: payee?.name ?? '', tax_number: '', vat_number: '', bank: payee?.bank ?? '', branch: '', account: '', account_type: types[0], password: '', mine: false });
    const t = (k: 'legal_name' | 'tax_number' | 'vat_number' | 'bank' | 'branch' | 'account') => ({ value: f.data[k], onChange: (e: { target: { value: string } }) => f.setData(k, e.target.value), error: f.errors[k] });
    return <form className="space-y-4" autoComplete="off" onSubmit={(e) => { e.preventDefault(); f.post('/portal/earnings/bank', { preserveScroll: true, onSuccess: done, onError: () => f.setData('password', '') }); }}>
        <Select label="Who gets the money?" value={f.data.kind} onChange={(e) => f.setData('kind', e.target.value as 'person' | 'company')}><option value="person">Me</option><option value="company">My company</option></Select>
        <Field label={f.data.kind === 'company' ? 'Registered company name' : 'Your full name'} help="Exactly as on the bank account." required maxLength={160} {...t('legal_name')} />
        <div className="grid gap-4 sm:grid-cols-2"><Field label="Bank" required maxLength={80} {...t('bank')} /><Field label="Branch code" required inputMode="numeric" maxLength={8} {...t('branch')} /><Field label="Account number" required inputMode="numeric" maxLength={20} {...t('account')} /><Select label="Kind of account" value={f.data.account_type} onChange={(e) => f.setData('account_type', e.target.value)} error={f.errors.account_type}>{types.map((x) => <option key={x}>{x}</option>)}</Select><Field label="Tax number" optional inputMode="numeric" maxLength={10} {...t('tax_number')} /><Field label="VAT number" optional inputMode="numeric" maxLength={10} {...t('vat_number')} /></div>
        <Field label="Your password" help="So we know it is you." type="password" autoComplete="current-password" required value={f.data.password} onChange={(e) => f.setData('password', e.target.value)} error={f.errors.password} />
        <Tick checked={f.data.mine} onChange={(e) => f.setData('mine', e.target.checked)} error={f.errors.mine}>This account belongs to me or my company</Tick>
        <Button type="submit" busy={f.processing} className="w-full">Save</Button><p className="text-sm text-muted">We store this encrypted, show only the last four digits, and email you whenever it changes.</p>
    </form>;
}
