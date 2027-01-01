import { Button, ButtonLink, cx, Dialog, Empty, Field, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, useShared } from '@/lib/shared';
import { clock, longDay } from '@/lib/times';
import { Link, router, useForm } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import { useState } from 'react';

type M = { id: number; reference: string; start: string; mode: string; language: string; with: string; status: 'booked' | 'attended' | 'missed' | 'cancelled'; started: boolean; moves: number; reason: string | null; next: string | null; nextOn: string | null; join: string | null; name: string; company: string | null; email: string; phone: string | null; message: string; lead: number | null; service: string | null; result: { href: string; score: number } | null };
type Props = { waiting: M[]; coming: M[]; past: M[]; mine: { active: boolean; stale: boolean }; all: boolean; hosts: { id: number; name: string; active: boolean; stale: boolean }[] };

export default function Meetings({ waiting, coming, past, mine: me, all, hosts }: Props) {
    const { me: user } = useShared();
    const [tab, setTab] = useState<'coming' | 'past' | 'people'>('coming');
    const [done, setDone] = useState<M | null>(null);
    const [stop, setStop] = useState<M | null>(null);
    const nobody = !me.active && !hosts.some((h) => h.active);
    const tabs = [['coming', `Coming (${coming.length})`], ['past', 'Past'], ...(hosts.length ? [['people', 'Who takes meetings']] : [])];
    return (
        <HqLayout title="Meetings" lead={all ? 'Every call booked on the website.' : 'Your calls with clients.'} action={<ButtonLink kind={nobody ? 'main' : 'line'} href="/hq/meeting-times">{me.active ? 'My meeting times' : 'Open my meeting times'}</ButtonLink>}>
            {me.stale && <p role="alert" className="mb-5 flex gap-3 rounded-ctl bg-red-wash p-4 font-medium text-red"><CircleAlert size={20} className="mt-0.5 shrink-0" aria-hidden />We cannot read your linked calendar, so nobody can book you. Open your meeting times and paste the link again.</p>}
            {waiting.length > 0 && <section className="mb-8" aria-labelledby="waiting"><h2 id="waiting" className="mb-3 text-xl">How did these go?</h2><ul className="space-y-4">{waiting.map((m) => <Row key={m.id} m={m} all={all} act={<><Button small onClick={() => setDone(m)}>We spoke</Button><Button small kind="line" onClick={() => router.put(`/hq/meetings/${m.id}`, { status: 'missed' }, { preserveScroll: true })}>They missed it</Button></>} />)}</ul></section>}
            <div role="group" aria-label="Show" className="mb-5 flex flex-wrap gap-2">{tabs.map(([k, l]) => <button key={k} type="button" aria-pressed={tab === k} onClick={() => setTab(k as typeof tab)} className={cx('min-h-11 rounded-ctl border-[1.5px] px-4 font-medium', tab === k ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}>{l}</button>)}</div>
            {tab === 'coming' && (coming.length ? <ul className="space-y-4">{coming.map((m) => <Row key={m.id} m={m} all={all} act={<>{m.join && m.with === user?.name && <a className="btn btn-main btn-sm" href={m.join} target="_blank" rel="noopener">Join</a>}{m.started ? <Button small kind="line" onClick={() => setDone(m)}>We spoke</Button> : <Button small kind="line" onClick={() => setStop(m)}>Cancel it</Button>}</>} />)}</ul> : <Empty title="No calls coming up">{nobody ? 'Nobody can be booked yet. Open your meeting times to start.' : 'When someone books on the website, it shows here straight away.'}</Empty>)}
            {tab === 'past' && (past.length ? <ul className="space-y-4">{past.map((m) => <Row key={m.id} m={m} all={all} act={m.status !== 'cancelled' && <Button small kind="line" onClick={() => setDone(m)}>Change the note</Button>} />)}</ul> : <Empty title="Nothing here yet">Finished and cancelled calls will show here.</Empty>)}
            {tab === 'people' && <ul className="panel divide-y divide-line">{hosts.map((h) => <li key={h.id} className="flex flex-wrap items-center gap-4 px-5 py-4 sm:px-6"><h3 className="flex-1 text-base">{h.name}</h3>{h.stale ? <Tag tone="bad">Calendar link broken</Tag> : h.active ? <Tag tone="good">Open for bookings</Tag> : <Tag>Closed</Tag>}<ButtonLink small kind="line" href={`/hq/meeting-times/${h.id}`}>Times<span className="sr-only"> of {h.name}</span></ButtonLink></li>)}</ul>}
            <Dialog open={!!done} onClose={() => setDone(null)} title={done ? `Your call with ${done.name}` : ''}>{done && <Outcome m={done} close={() => setDone(null)} />}</Dialog>
            <Dialog open={!!stop} onClose={() => setStop(null)} title="Cancel this call?">{stop && <><p>{stop.name} gets an email with a link to choose another time.</p><div className="mt-5 flex gap-3"><Button kind="risk" onClick={() => router.post(`/hq/meetings/${stop.id}/cancel`, {}, { preserveScroll: true, onFinish: () => setStop(null) })}>Cancel the call</Button><Button kind="line" onClick={() => setStop(null)}>Keep it</Button></div></>}</Dialog>
        </HqLayout>
    );
}

function Row({ m, act, all }: { m: M; act: React.ReactNode; all: boolean }) {
    const canLead = useShared().me?.can.includes('leads.view');
    return (
        <li className="panel grid gap-x-7 gap-y-4 p-5 sm:p-6 lg:grid-cols-[170px_1fr_auto]">
            <div><p className="font-display text-2xl leading-tight font-semibold text-navy">{clock(m.start)}</p><p>{longDay(m.start)}</p></div>
            <div className="min-w-0"><div className="flex flex-wrap items-center gap-2.5"><h3 className="text-lg">{m.lead && canLead ? <Link href={`/hq/leads/${m.lead}`} className="hover:underline">{m.name}{m.company && `, ${m.company}`}</Link> : <>{m.name}{m.company && `, ${m.company}`}</>}</h3>{m.status === 'attended' && <Tag tone="good">We spoke</Tag>}{m.status === 'missed' && <Tag tone="warn">Missed</Tag>}{m.status === 'cancelled' && <Tag>Cancelled</Tag>}</div>
                <p className="text-sm text-muted">{m.mode === 'video' ? 'Video call' : 'Phone call'}, {m.language}{all && `, with ${m.with}`}{m.service && `. About ${m.service}`}{m.moves > 0 && `. Moved ${m.moves === 1 ? 'once' : `${m.moves} times`}`}</p>
                {m.next ? <p className="mt-2"><b>Next:</b> {m.next}{m.nextOn && `, by ${day(m.nextOn)}`}</p> : <p className="mt-2 line-clamp-3 max-w-2xl">{m.message}</p>}{m.reason && <p className="mt-2 text-muted">Why: {m.reason}</p>}
                <p className="mt-2 flex flex-wrap gap-x-5 gap-y-1">{m.phone && <a className="link" href={`tel:${m.phone.replace(/[^\d+]/g, '')}`}>{m.phone}</a>}<a className="link break-all" href={`mailto:${m.email}`}>{m.email}</a>{m.result && <a className="link" href={m.result.href} target="_blank" rel="noopener">Their result, {m.result.score} out of 100</a>}</p></div>
            <div className="flex flex-wrap items-start gap-2">{act}</div>
        </li>
    );
}

function Outcome({ m, close }: { m: M; close: () => void }) {
    const f = useForm({ status: 'attended', next_step: m.next ?? '', next_on: m.nextOn ?? '' });
    return <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.put(`/hq/meetings/${m.id}`, { preserveScroll: true, onSuccess: close }); }}><Field autoFocus label="What happens next?" required placeholder="Send the pricing review proposal" maxLength={300} value={f.data.next_step} onChange={(e) => f.setData('next_step', e.target.value)} error={f.errors.next_step} /><Field label="By when?" optional type="date" value={f.data.next_on} onChange={(e) => f.setData('next_on', e.target.value)} error={f.errors.next_on} /><Button type="submit" busy={f.processing} className="w-full">Save</Button></form>;
}
