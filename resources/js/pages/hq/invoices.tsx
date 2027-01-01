import { ButtonLink, cx, Empty, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { type State, stateTone } from '@/lib/invoice';
import { day, money, useShared } from '@/lib/shared';
import { Link } from '@inertiajs/react';

export type I = { id: number; number: string | null; label: string; state: State; name: string; company: string | null; leadId: number; total: number; balance: number; issued: string | null; due: string | null; on: string | null };
type Props = { invoices: { data: I[]; prev_page_url: string | null; next_page_url: string | null }; sums: { owed: number; overdue: number; month: number }; proofs: { id: number; invoiceId: number; number: string; client: string; amount: number; status: string; note: string | null }[]; waiting: number; states: Record<State, string>; show: string };

export default function Invoices({ invoices, sums, proofs, waiting, states, show }: Props) {
    const { me } = useShared();
    const can = me?.can.includes('billing.edit');
    return (
        <HqLayout title="Money" lead="Invoices go out by themselves when a client accepts a proposal." action={can && <ButtonLink kind="line" href="/hq/accounting">{waiting > 0 ? `Accounting (${waiting} waiting)` : 'Accounting'}</ButtonLink>}>
            <dl className="panel mb-6 grid divide-y divide-line sm:grid-cols-3 sm:divide-x sm:divide-y-0">{[['Received this month', sums.month, ''], ['Still to come in', sums.owed, ''], ['Overdue', sums.overdue, sums.overdue > 0 ? 'text-red' : '']].map(([l, v, c]) => <div key={l as string} className="flex items-baseline justify-between gap-4 px-5 py-4 sm:block sm:px-6"><dt>{l}</dt><dd className={cx('font-display text-2xl font-semibold', (c as string) || 'text-navy')}>{money(v as number)}</dd></div>)}</dl>
            {proofs.length > 0 && <section className="panel mb-6 border-l-4 border-l-gold p-5 sm:p-6"><h2 className="text-lg">Check these against the bank</h2><ul className="mt-2 divide-y divide-line">{proofs.map((p) => <li key={p.id} className="flex flex-wrap items-center justify-between gap-3 py-3"><span><b>{p.client}</b> {p.status === 'proof' ? 'says they paid' : 'paid online, but it does not match:'} {money(p.amount)}<span className="block text-sm text-muted">{p.number}{p.note && `. ${p.note}`}</span></span><ButtonLink small kind="line" href={`/hq/invoices/${p.invoiceId}`}>Check it</ButtonLink></li>)}</ul></section>}
            <nav aria-label="Filter" className="mb-5 flex flex-wrap gap-2">{[['', 'All'], ['open', 'To be paid'], ['overdue', 'Overdue'], ['paid', 'Paid'], ['draft', 'Not sent yet']].map(([k, l]) => <Link key={k} href={k ? `/hq/invoices?show=${k}` : '/hq/invoices'} aria-current={show === k ? 'true' : undefined} className={cx('flex min-h-11 items-center rounded-ctl border-[1.5px] px-4 font-medium', show === k ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}>{l}</Link>)}</nav>
            {invoices.data.length ? <ul className="panel divide-y divide-line">{invoices.data.map((i) => <li key={i.id}><Link href={`/hq/invoices/${i.id}`} className="group grid gap-x-6 gap-y-1.5 px-5 py-4 hover:bg-wash sm:px-6 md:grid-cols-[1fr_150px_250px] md:items-center"><span className="min-w-0"><b className="font-semibold text-navy group-hover:underline">{i.company ?? i.name}</b><span className="block text-sm text-muted">{i.number ? `${i.number}, ` : ''}{i.label}</span></span><span className="font-display font-semibold text-navy">{money(i.total)}</span><span className="flex flex-wrap items-center gap-2 text-sm"><Tag tone={stateTone[i.state]}>{states[i.state]}</Tag><span className="text-muted">{i.state === 'draft' ? (i.on ? `Goes out ${day(i.on)}` : 'Send it when ready') : i.balance > 0 && i.due ? `Due ${day(i.due)}` : ''}</span></span></Link></li>)}</ul> : <Empty title={show ? 'Nothing here' : 'No invoices yet'}>{show ? 'Choose another group above.' : 'The first one is made when a client accepts a proposal.'}</Empty>}
            {(invoices.prev_page_url || invoices.next_page_url) && <nav aria-label="Pages" className="mt-5 flex justify-between">{invoices.prev_page_url ? <Link className="btn btn-line btn-sm" href={invoices.prev_page_url}>Newer</Link> : <span />}{invoices.next_page_url && <Link className="btn btn-line btn-sm" href={invoices.next_page_url}>Older</Link>}</nav>}
        </HqLayout>
    );
}
