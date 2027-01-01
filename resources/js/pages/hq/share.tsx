import { Cards } from '@/components/share';
import { Button, ButtonLink, cx, Empty, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { type Card, type MyLink } from '@/lib/share';
import { money, useShared } from '@/lib/shared';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

export type Totals = { opens: number; checks: number; leads: number; clients: number; money: number } | null;
export type Row = { id: number; name: string; headline: string; line: string; look: string; campaign: string | null; problem: string | null; service: string | null; sector: string | null; state: keyof typeof states; image: string };
export const states = { draft: ['plain', 'Draft'], review: ['warn', 'Waiting for approval'], live: ['good', 'Live'], later: ['info', 'Starts later'], service: ['info', 'Waits for its service'], expired: ['plain', 'Ended'], withdrawn: ['plain', 'Withdrawn'] } as const;

export function Numbers({ t }: { t: NonNullable<Totals> }) {
    return <dl className="flex flex-wrap gap-x-5 gap-y-1 text-sm">{([['Opens', t.opens], ['Checks', t.checks], ['Leads', t.leads], ['Clients', t.clients], ['Received', money(t.money)]] as const).map(([l, v]) => <div key={l} className="flex gap-1.5"><dt className="text-muted">{l}</dt><dd className="font-semibold">{v}</dd></div>)}</dl>;
}

export default function ShareLibrary({ cards, problems, mine }: { cards: (Row & { totals: Totals })[]; problems: Record<string, string>; mine: { cards: Card[]; link: MyLink } }) {
    const { me } = useShared();
    const edit = me?.can.includes('content.edit');
    const approve = me?.can.includes('content.publish');
    const [tab, setTab] = useState<'all' | 'wait' | 'mine'>('all');
    const wait = cards.filter((c) => c.state === 'draft' || c.state === 'review');
    const list = tab === 'wait' ? wait : cards;
    return (
        <HqLayout title="Share library" lead="Approved cards that staff, clients and leads can send from their own accounts." action={edit && <Button kind={wait.length && approve ? 'line' : 'main'} onClick={() => router.post('/hq/share')}>Make a card</Button>}>
            <div role="group" aria-label="Show" className="mb-5 flex flex-wrap gap-2">{([['all', `All cards (${cards.length})`], ['wait', `Not approved (${wait.length})`], ['mine', 'Share as the team']] as const).map(([k, l]) => <button key={k} type="button" aria-pressed={tab === k} onClick={() => setTab(k)} className={cx('min-h-11 rounded-ctl border-[1.5px] px-4 font-medium', tab === k ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}>{l}</button>)}</div>
            {tab === 'mine' ? <><p className="mb-5 text-muted">Your link counts opens and leads for the company. Staff never earn from it.</p><Cards cards={mine.cards} link={mine.link} /></> : <>
                {tab === 'wait' && approve && wait.length > 0 && <div className="mb-5 flex flex-wrap items-center justify-between gap-4 rounded-box border border-line bg-white p-5"><p className="max-w-xl">Look at each picture and headline below. Approve them together if every one is right, or open a card to change it.</p><Button onClick={() => router.post('/hq/share/approve', { ids: wait.map((c) => c.id) }, { preserveScroll: true })}>Approve all {wait.length}</Button></div>}
                {list.length ? <ul className="grid gap-5 sm:grid-cols-2 2xl:grid-cols-3">{list.map((c) => <li key={c.id} className="overflow-hidden rounded-box border border-line bg-white"><Link href={`/hq/share/${c.id}`} className="group block hover:bg-wash"><img src={c.image} alt={`${c.headline}. ${c.line}`} width={1200} height={630} loading="lazy" className="block aspect-[1200/630] w-full border-b border-line" /><span className="flex items-start justify-between gap-3 px-4 pt-4"><b className="text-navy group-hover:underline">{c.name}</b><Tag tone={states[c.state][0]}>{states[c.state][1]}</Tag></span><span className="block px-4 pb-3 text-sm text-muted">{c.problem ? problems[c.problem] : c.sector ?? c.campaign ?? 'For everyone'}</span></Link>{c.totals && <div className="border-t border-line px-4 py-3"><Numbers t={c.totals} /></div>}</li>)}</ul> : <Empty title={tab === 'wait' ? 'Every card is approved' : 'No cards yet'}>{tab === 'wait' ? 'New and changed cards wait here.' : 'Make your first card.'}</Empty>}
            </>}
            {me?.can.includes('referrals.view') && <p className="mt-7"><ButtonLink small kind="line" href="/hq/referrals">See who shared and what came of it</ButtonLink></p>}
        </HqLayout>
    );
}
