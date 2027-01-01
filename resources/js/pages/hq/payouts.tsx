import { PageError } from '@/components/earn';
import { Area, Brackets, Button, ButtonLink, cx, Dialog, Empty, Field, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, exact, money } from '@/lib/shared';
import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type D = { id: number; person: string; name: string; kind: string; bank: string; branch: string; last4: string; type: string; tax: boolean; vat: string | null; shared: boolean };
type Props = { people: { id: number; name: string; amount: number; stop: string | null; last4: string | null }[]; details: D[]; payouts: { id: number; number: string; status: keyof typeof tone; people: number; net: number; by: string; approver: string | null; when: string }[]; statuses: Record<string, string>; minimum: number; may: { prepare: boolean; approve: boolean } };
export const tone = { ready: 'warn', approved: 'info', done: 'good', cancelled: 'plain' } as const;

export default function Payouts({ people, details, payouts, statuses, minimum, may }: Props) {
    const due = people.filter((p) => !p.stop);
    const [check, setCheck] = useState<D | null>(null);
    const [busy, setBusy] = useState(false);
    return (
        <HqLayout title="Payouts" lead="One person prepares, another approves. We make a file for your bank and never move money ourselves." action={<ButtonLink kind="line" href="/hq/commissions">Commission</ButtonLink>}>
            <PageError name="prepare" />
            {details.length > 0 && <section className="panel mb-7 p-5 sm:p-6"><h2 className="text-lg">Bank details to check</h2><p className="text-muted">Phone the person on a number you already know before you accept.</p><ul className="mt-2 divide-y divide-line">{details.map((d) => <li key={d.id} className="flex flex-wrap items-center justify-between gap-3 py-3"><div className="min-w-0 flex-1 basis-60"><b>{d.person}</b><p className="text-sm text-muted">{d.name}, {d.bank} ending {d.last4}</p>{d.shared && <p className="mt-1 font-medium text-red">Someone else is paid into the same account.</p>}</div>{may.prepare && <Button small kind="line" onClick={() => setCheck(d)}>Check<span className="sr-only"> {d.person}</span></Button>}</li>)}</ul></section>}
            <section className="mb-8" aria-labelledby="due"><Brackets><div className="bg-white p-5 sm:p-6"><div className="flex flex-wrap items-center justify-between gap-4"><div><h2 id="due" className="text-xl">{due.length === 0 ? 'Nobody can be paid yet' : due.length === 1 ? 'One person can be paid' : `${due.length} people can be paid`}</h2><p className="text-muted">{due.length ? `${exact(due.reduce((a, p) => a + p.amount, 0))} before tax` : `The smallest payout is ${money(minimum)}.`}</p></div>{may.prepare && due.length > 0 && <Button busy={busy} onClick={() => router.post('/hq/payouts', {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Prepare a payout</Button>}</div>
                {people.length > 0 && <ul className="mt-4 divide-y divide-line border-t border-line">{people.map((p) => <li key={p.id} className="flex flex-wrap items-center justify-between gap-x-5 py-3"><div className="min-w-0 flex-1 basis-52"><b>{p.name}</b><p className={cx('text-sm', p.stop ? 'text-gold-deep' : 'text-muted')}>{p.stop ?? `Account ending ${p.last4}`}</p></div><b className={p.amount < 0 ? 'text-red' : undefined}>{exact(p.amount)}</b></li>)}</ul>}</div></Brackets></section>
            <h2 className="mb-4 text-xl">Earlier payouts</h2>
            {payouts.length ? <ul className="panel divide-y divide-line">{payouts.map((p) => <li key={p.id}><Link href={`/hq/payouts/${p.id}`} className="flex flex-wrap items-center gap-x-6 gap-y-2 px-5 py-4 hover:bg-wash sm:px-6"><div className="min-w-0 flex-1 basis-52"><b>{p.number}</b><span className="block text-sm text-muted">{day(p.when)}, prepared by {p.by}{p.approver && `, approved by ${p.approver}`}</span></div><span>{p.people === 1 ? 'One person' : `${p.people} people`}, <b>{exact(p.net)}</b></span><Tag tone={tone[p.status]}>{statuses[p.status]}</Tag></Link></li>)}</ul> : <Empty title="No payouts yet">Each one stays here with its bank file and statements.</Empty>}
            <Dialog open={!!check} onClose={() => setCheck(null)} title={`Bank details of ${check?.person}`}>{check && <Check d={check} done={() => setCheck(null)} />}</Dialog>
        </HqLayout>
    );
}

function Check({ d, done }: { d: D; done: () => void }) {
    const f = useForm({ ok: true, withhold: '', note: '' });
    const go = (ok: boolean) => { f.transform((x) => ({ ok, withhold: ok ? x.withhold : null, note: x.note || null })); f.put(`/hq/payees/${d.id}`, { preserveScroll: true, onSuccess: done }); };
    return <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); go(true); }}><dl className="divide-y divide-line">{[['Account holder', `${d.name}${d.kind === 'company' ? ', a company' : ''}`], ['Bank', `${d.bank}, branch ${d.branch}`], ['Account', `Ending ${d.last4}, ${d.type.toLowerCase()}`], ['Tax number', d.tax ? 'Given' : 'Not given'], ...(d.vat ? [['VAT number', d.vat]] : [])].map(([k, v]) => <div key={k} className="flex justify-between gap-4 py-2"><dt className="text-muted">{k}</dt><dd className="text-right">{v}</dd></div>)}</dl>{d.shared && <p className="rounded-ctl bg-red-wash p-3 font-medium text-red">Someone else is paid into the same account. Find out why first.</p>}<Field label="Tax to hold back" help="Ask your accountant. Use 0 if nothing is held back." after="%" inputMode="decimal" value={f.data.withhold} onChange={(e) => f.setData('withhold', e.target.value.replace(/[^\d.]/g, ''))} error={f.errors.withhold} /><Area label="Note" optional={!d.shared} help="Needed if something is wrong. The person sees it then." rows={2} maxLength={300} value={f.data.note} onChange={(e) => f.setData('note', e.target.value)} error={f.errors.note} /><div className="flex flex-wrap gap-3"><Button type="submit" busy={f.processing} className="flex-1">Accept</Button><Button kind="line" disabled={f.processing} onClick={() => go(false)}>Something is wrong</Button></div></form>;
}
