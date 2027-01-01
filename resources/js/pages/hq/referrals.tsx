import { Area, Button, ButtonLink, cx, Dialog, Empty, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, useShared } from '@/lib/shared';
import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

type R = { id: number; reference: string; by: string; linkId: number; paused: boolean; staff: boolean; card: string | null; channel: string; state: string; leadId: number | null; who: string | null; since: string; review: 'clear' | 'review' | 'allowed' | 'refused'; flags: string[]; never: string[]; note: string | null; reviewedBy: string | null; declared: { works_there: boolean; public_sector: boolean } | null };
type Props = { list: { data: R[]; prev_page_url: string | null; next_page_url: string | null }; waiting: number; states: Record<string, string>; show: string; open: boolean; sharers: number };

export default function Referrals({ list, waiting, states, show, open, sharers }: Props) {
    const { me } = useShared();
    const can = me?.can.includes('referrals.review');
    const [act, setAct] = useState<{ r: R; what: 'yes' | 'no' | 'pause' | 'open' } | null>(null);
    return (
        <HqLayout title="Referrals" lead={open ? `Earning is open. ${sharers === 1 ? 'One person' : `${sharers} people`} agreed to the terms.` : 'People can share already. Earning opens once every rate is approved and the terms are published.'} action={me?.can.includes('settings.edit') && <ButtonLink kind="line" href="/hq/share-terms">Terms</ButtonLink>}>
            <nav aria-label="Filter" className="mb-5 flex flex-wrap gap-2">{[['', 'All'], ['check', `To check (${waiting})`]].map(([k, l]) => <Link key={k} href={k ? '/hq/referrals?show=check' : '/hq/referrals'} aria-current={show === k ? 'true' : undefined} className={cx('flex min-h-11 items-center rounded-ctl border-[1.5px] px-4 font-medium', show === k ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}>{l}</Link>)}</nav>
            {list.data.length ? <ul className="panel divide-y divide-line">{list.data.map((r) => <li key={r.id} className="px-5 py-4 sm:px-6"><div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-0 flex-1 basis-64"><p><b>{r.by}</b>{r.staff && ' (staff)'} sent {r.leadId ? (me?.can.includes('leads.view') ? <Link className="link" href={`/hq/leads/${r.leadId}`}>{r.who}</Link> : r.who) : 'someone who finished a check'}</p><p className="text-sm text-muted">{r.reference}, {r.channel}{r.card && `, “${r.card}”`}, {day(r.since)}{r.paused && '. Link paused'}</p></div><Tag tone={r.state === 'client' ? 'good' : r.state === 'meeting' || r.state === 'contact' ? 'info' : 'plain'}>{states[r.state]}</Tag></div>
                {r.never.map((n) => <p key={n} className="mt-2 text-sm">No reward: {n}</p>)}
                {r.review !== 'clear' && <div className={cx('mt-3 rounded-ctl p-3', r.review === 'review' ? 'bg-gold-wash text-gold-deep' : 'bg-wash')}><ul className="list-disc pl-5">{r.flags.map((x) => <li key={x}>{x}</li>)}</ul>{r.review !== 'review' && <p className="mt-1">{r.review === 'allowed' ? 'Allowed' : 'Refused'} by {r.reviewedBy}: {r.note}</p>}</div>}
                {can && !r.staff && <div className="mt-3 flex flex-wrap gap-2.5">{r.review === 'review' && <><Button small kind="line" onClick={() => setAct({ r, what: 'yes' })}>Allow<span className="sr-only"> {r.reference}</span></Button><Button small kind="line" onClick={() => setAct({ r, what: 'no' })}>Refuse<span className="sr-only"> {r.reference}</span></Button></>}<Button small kind="line" onClick={() => setAct({ r, what: r.paused ? 'open' : 'pause' })}>{r.paused ? 'Open their link' : 'Pause their link'}<span className="sr-only"> for {r.by}</span></Button></div>}</li>)}</ul> : <Empty title={show ? 'Nothing to check' : 'No referrals yet'}>{show ? 'Referrals that look unusual wait here for a person to decide.' : 'They appear when someone finishes a check or writes to us through a shared link.'}</Empty>}
            {(list.prev_page_url || list.next_page_url) && <nav aria-label="Pages" className="mt-5 flex justify-between">{list.prev_page_url ? <Link className="btn btn-line btn-sm" href={list.prev_page_url}>Newer</Link> : <span />}{list.next_page_url && <Link className="btn btn-line btn-sm" href={list.next_page_url}>Older</Link>}</nav>}
            <Dialog open={!!act} onClose={() => setAct(null)} title={act ? { yes: 'Allow this referral?', no: 'Refuse this referral?', pause: `Pause the link of ${act.r.by}?`, open: `Open the link of ${act.r.by} again?` }[act.what] : ''}>{act && <Act {...act} done={() => setAct(null)} />}</Dialog>
        </HqLayout>
    );
}

function Act({ r, what, done }: { r: R; what: 'yes' | 'no' | 'pause' | 'open'; done: () => void }) {
    const f = useForm({ text: '' });
    const e = f.errors as Record<string, string>;
    const link = what === 'pause' || what === 'open';
    return <form className="space-y-5" onSubmit={(x) => { x.preventDefault(); f.transform((d) => (link ? { pause: what === 'pause', reason: d.text } : { yes: what === 'yes', note: d.text })); f.put(link ? `/hq/share-links/${r.linkId}` : `/hq/referrals/${r.id}`, { preserveScroll: true, onSuccess: done }); }}><p>{{ yes: 'It can earn once the client has paid and the sharer has answered two questions.', no: 'The sharer sees your reason.', pause: 'The link still opens our website, but nothing is counted.', open: 'New visits count again.' }[what]}</p>{what !== 'open' && <Area autoFocus label="Why?" required rows={2} maxLength={300} value={f.data.text} onChange={(x) => f.setData('text', x.target.value)} error={e.note ?? e.reason} />}<Button type="submit" busy={f.processing} className="w-full">{{ yes: 'Allow it', no: 'Refuse it', pause: 'Pause the link', open: 'Open the link' }[what]}</Button></form>;
}
