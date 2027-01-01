import { Amounts, type Note, Notes, PageError, Status } from '@/components/earn';
import { Area, Brackets, Button, ButtonLink, cx, Dialog, Empty } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, exact, useShared } from '@/lib/shared';
import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type L = { id: number; name: string; role: 'affiliate' | 'agent'; kind: 'earn' | 'reverse'; client: string; invoice: string; invoiceId: number; paid: number; amount: number; formula: string; status: 'waiting' | 'ready' | 'approved' | 'paid' | 'cancelled'; from: string; stop: string | null; held: string | null; by: string | null; notes: Note[] };
type Props = { lines: { data: L[]; prev_page_url: string | null; next_page_url: string | null }; sums: { waiting: number; ready: number; approved: number; paid: number }; statuses: Record<string, string>; show: string; asked: number; open: boolean };

export default function Commissions({ lines, sums, statuses, show, asked, open }: Props) {
    const { me } = useShared();
    const can = !!me?.can.includes('commissions.prepare');
    const free = lines.data.filter((l) => l.status === 'ready' && !l.stop);
    const [off, setOff] = useState<number[]>([]);
    const [hold, setHold] = useState<L | null>(null);
    const [busy, setBusy] = useState(false);
    const picked = free.filter((l) => !off.includes(l.id));
    return (
        <HqLayout title="Commission" lead={open ? 'Every line starts from money a client has paid.' : 'Earning is not open yet. Approve every rate in Settings and publish the terms first.'} action={<ButtonLink kind="line" href="/hq/payouts">Payouts</ButtonLink>}>
            <PageError name="approve" />
            <div className="mb-6"><Amounts items={[['Waiting', sums.waiting], ['To approve', sums.ready], ['Approved, not paid', sums.approved], ['Paid to date', sums.paid]]} /></div>
            <nav aria-label="Filter" className="mb-5 flex flex-wrap gap-2">{[...Object.entries(statuses), ['asked', `Questions (${asked})`]].map(([k, l]) => <Link key={k} href={`/hq/commissions?show=${k}`} aria-current={show === k ? 'true' : undefined} className={cx('flex min-h-11 items-center rounded-ctl border-[1.5px] px-4 font-medium', show === k ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}>{l}</Link>)}</nav>
            {can && show === 'ready' && free.length > 0 && <div className="mb-5"><Brackets><div className="flex flex-wrap items-center justify-between gap-4 bg-white p-5 sm:px-6"><p className="text-lg"><b>{picked.length === 1 ? 'One line' : `${picked.length} lines`}</b> chosen, {exact(picked.reduce((a, l) => a + l.amount, 0))}</p><Button busy={busy} disabled={!picked.length} onClick={() => router.post('/hq/commissions/approve', { ids: picked.map((l) => l.id) }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Approve</Button></div></Brackets></div>}
            {lines.data.length ? <ul className="panel divide-y divide-line">{lines.data.map((l) => <li key={l.id} className="flex gap-4 px-5 py-4 sm:px-6">{can && show === 'ready' && <span className="w-6 shrink-0 pt-1">{!l.stop && <input type="checkbox" className="size-5 accent-blue" aria-label={`Approve ${l.name}, ${exact(l.amount)}`} checked={!off.includes(l.id)} onChange={() => setOff(off.includes(l.id) ? off.filter((x) => x !== l.id) : [...off, l.id])} />}</span>}
                <div className="min-w-0 flex-1"><div className="flex flex-wrap items-start justify-between gap-x-5 gap-y-1"><div className="min-w-0 flex-1 basis-60"><p><b>{l.name}</b><span className="text-muted">, {l.role}</span></p><p className="text-sm text-muted">{l.client}, {me?.can.includes('billing.view') ? <Link className="link" href={`/hq/invoices/${l.invoiceId}`}>{l.invoice}</Link> : l.invoice}, {l.paid < 0 ? `${exact(-l.paid)} went back` : `${exact(l.paid)} received`}</p><p className="mt-1">{l.formula}</p></div><div className="flex items-center gap-3 sm:block sm:text-right"><b className="font-display text-lg">{exact(l.amount)}</b><div className="sm:mt-1"><Status s={l.status} names={statuses} /></div></div></div>
                    {l.status === 'waiting' && <p className="text-sm text-muted">Can be approved from {day(l.from)}</p>}{l.by && <p className="text-sm text-muted">Approved by {l.by}</p>}
                    {l.stop && <p className="mt-2 rounded-ctl bg-gold-wash p-3 text-gold-deep">{l.stop}</p>}
                    {can && <Notes notes={l.notes} to={`/hq/commissions/${l.id}/notes`} asker="team" beside={ ['waiting', 'ready'].includes(l.status) && l.kind === 'earn' && (l.held ? <button type="button" className="link min-h-11" onClick={() => router.put(`/hq/commissions/${l.id}`, { hold: false }, { preserveScroll: true })}>Release<span className="sr-only"> {l.name}</span></button> : <button type="button" className="link min-h-11" onClick={() => setHold(l)}>Put on hold<span className="sr-only"> {l.name}</span></button>)} />}</div></li>)}</ul> : <Empty title={show === 'asked' ? 'No open questions' : show === 'ready' ? 'Nothing to approve' : 'Nothing here'}>{show === 'ready' ? 'Lines come here when their waiting time is over.' : 'A line appears when a client someone brought has paid.'}</Empty>}
            {(lines.prev_page_url || lines.next_page_url) && <nav aria-label="Pages" className="mt-5 flex justify-between">{lines.prev_page_url ? <Link className="btn btn-line btn-sm" href={lines.prev_page_url}>Newer</Link> : <span />}{lines.next_page_url && <Link className="btn btn-line btn-sm" href={lines.next_page_url}>Older</Link>}</nav>}
            <Dialog open={!!hold} onClose={() => setHold(null)} title="Put this line on hold?">{hold && <Hold l={hold} done={() => setHold(null)} />}</Dialog>
        </HqLayout>
    );
}

function Hold({ l, done }: { l: L; done: () => void }) {
    const f = useForm({ hold: true, reason: '' });
    return <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.put(`/hq/commissions/${l.id}`, { preserveScroll: true, onSuccess: done }); }}><p>{l.name}, {exact(l.amount)}. It stays on hold until someone releases it.</p><Area autoFocus label="Why?" help="They see this." rows={2} maxLength={300} value={f.data.reason} onChange={(e) => f.setData('reason', e.target.value)} error={f.errors.reason} /><Button type="submit" busy={f.processing} className="w-full">Put on hold</Button></form>;
}
