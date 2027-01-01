import { SendCard } from '@/components/share';
import { Area, Brackets, Button, Dialog, Field, Select, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { type Card, type MyLink, type Texts } from '@/lib/share';
import { dayTime, useShared } from '@/lib/shared';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Numbers, type Row, states, type Totals } from './share';

type Props = { card: Row & { texts: Texts; serviceId: number | null; sectorId: number | null; from: string | null; until: string | null; asked: string | null; approved: string | null; approvedAt: string | null; note: string | null }; totals: Totals; services: { id: number; name: string }[]; sectors: { id: number; name: string }[]; looks: Record<string, string>; share: { cards: Card[]; link: MyLink } | null };

export default function ShareCard({ card: c, totals, services, sectors, looks, share }: Props) {
    const { me } = useShared();
    const page = usePage().props.errors as Record<string, string>;
    const edit = !!me?.can.includes('content.edit');
    const approve = !!me?.can.includes('content.publish');
    const [open, setOpen] = useState<'send' | 'back' | 'size' | null>(null);
    const [note, setNote] = useState('');
    const f = useForm({ name: c.name, headline: c.headline, line: c.line, look: c.look, campaign: c.campaign ?? '', service_id: c.serviceId ?? '', sector_id: c.sectorId ?? '', texts: c.texts, live_from: c.from ?? '', live_until: c.until ?? '' });
    const e = f.errors as Record<string, string>;
    const step = (s: string, n = '') => router.post(`/hq/share/${c.id}/step`, { step: s, note: n }, { preserveScroll: true, onSuccess: () => setOpen(null) });
    const text = (k: keyof Texts, label: string, help: string, rows: number, most: number) => <Area label={label} help={help} rows={rows} maxLength={most} value={f.data.texts[k]} onChange={(x) => f.setData('texts', { ...f.data.texts, [k]: x.target.value })} error={e[`texts.${k}`]} />;
    const waiting = c.state === 'draft' || c.state === 'review' || c.state === 'withdrawn';
    return (
        <HqLayout title={c.name} lead={<Link href="/hq/share" className="link">Share library</Link>} action={<Tag tone={states[c.state][0]}>{states[c.state][1]}</Tag>}>
            <div className="grid items-start gap-6 xl:grid-cols-[1fr_440px]">
                <form className="space-y-6 xl:order-first" onSubmit={(x) => { x.preventDefault(); f.put(`/hq/share/${c.id}`, { preserveScroll: true, onSuccess: () => f.setDefaults() }); }}><fieldset disabled={!edit} className="min-w-0 space-y-6">
                    <section className="panel space-y-5 p-5 sm:p-6"><h2 className="text-xl">The picture</h2><Field label="Headline" help="One question works best. Promise nothing." required maxLength={90} value={f.data.headline} onChange={(x) => f.setData('headline', x.target.value)} error={e.headline} /><Field label="Line under it" required maxLength={140} value={f.data.line} onChange={(x) => f.setData('line', x.target.value)} error={e.line} /><div className="grid gap-5 sm:grid-cols-2"><Select label="Colour" value={f.data.look} onChange={(x) => f.setData('look', x.target.value)}>{Object.entries(looks).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select><Field label="Name in the library" required maxLength={120} value={f.data.name} onChange={(x) => f.setData('name', x.target.value)} error={e.name} /></div><p className="text-sm text-muted">The logo, letters and corners are fixed.</p></section>
                    <section className="panel space-y-5 p-5 sm:p-6"><h2 className="text-xl">The words people send</h2>{text('social', 'LinkedIn, Facebook, X and Instagram', 'Under 240 letters. The link is added for them.', 3, 240)}{text('whatsapp', 'WhatsApp', 'Write {link} where their link should go.', 3, 500)}{text('subject', 'Email subject', '', 1, 120)}{text('email', 'Email', 'Write {link} where their link should go.', 7, 1500)}</section>
                    <section className="panel space-y-5 p-5 sm:p-6"><h2 className="text-xl">Where and when</h2><div className="grid gap-5 sm:grid-cols-2"><Select label="Service" help="The link opens this service’s free check." value={f.data.service_id} onChange={(x) => f.setData('service_id', x.target.value)}><option value="">All free checks</option>{services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select><Select label="Sector" help="Used to group cards." value={f.data.sector_id} onChange={(x) => f.setData('sector_id', x.target.value)}><option value="">Every sector</option>{sectors.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select><Field label="From" optional type="date" value={f.data.live_from} onChange={(x) => f.setData('live_from', x.target.value)} error={e.live_from} /><Field label="Until" optional type="date" value={f.data.live_until} onChange={(x) => f.setData('live_until', x.target.value)} error={e.live_until} /></div><Field label="Campaign" optional maxLength={80} value={f.data.campaign} onChange={(x) => f.setData('campaign', x.target.value)} error={e.campaign} /></section>
                    {edit && f.isDirty && <div className="sticky bottom-3 flex flex-wrap items-center gap-4 rounded-box border border-navy bg-white p-4 shadow-lg"><Button type="submit" busy={f.processing}>Save</Button>{c.state === 'live' && <span>A changed card must be approved again.</span>}</div>}
                </fieldset></form>
                <div className="order-first space-y-6 xl:sticky xl:top-6 xl:order-last">
                    <Brackets><section className="bg-white p-4 sm:p-5"><img src={c.image} alt={`${c.headline}. ${c.line}`} width={1200} height={630} className="w-full border border-line" /><button type="button" className="link mt-2 min-h-11" onClick={() => setOpen('size')}>See the phone sizes</button>
                        {c.note && <p className="mt-2 rounded-ctl bg-gold-wash p-3 text-gold-deep"><b>Sent back:</b> {c.note}</p>}{page.step && <p role="alert" className="mt-2 font-medium text-red">{page.step}</p>}
                        {c.state === 'service' && <p className="mt-2 text-muted">Approved. It appears once {c.service} is live.</p>}{c.approved && <p className="mt-2 text-sm text-muted">Approved by {c.approved}, {dayTime(c.approvedAt!)}</p>}{c.state === 'review' && <p className="mt-2 text-sm text-muted">{c.asked} asked for approval.</p>}
                        {!f.isDirty && <div className="mt-4 grid gap-2.5">{waiting && approve && <Button onClick={() => step('approve')}>Approve this card</Button>}{c.state === 'review' && approve && <Button kind="line" onClick={() => setOpen('back')}>Send it back</Button>}{c.state !== 'review' && waiting && edit && !approve && <Button onClick={() => step('ask')}>Ask for approval</Button>}{share && <Button onClick={() => setOpen('send')}>Share it as the team</Button>}{!waiting && approve && <Button kind="line" onClick={() => step('withdraw')}>Withdraw it</Button>}</div>}
                    </section></Brackets>
                    {totals && <section className="panel p-5"><h2 className="mb-2 text-lg">What came of it</h2><Numbers t={totals} /></section>}
                </div>
            </div>
            <Dialog open={open === 'send'} onClose={() => setOpen(null)} title="Share this card" wide>{share && <SendCard c={share.cards[0]} link={share.link} />}</Dialog>
            <Dialog open={open === 'size'} onClose={() => setOpen(null)} title="On a phone" wide><div className="grid grid-cols-2 gap-5"><figure><img src={`/cards/${c.id}.png?size=post&${c.image.split('?')[1]}`} alt="Post size" className="w-full border border-line" /><figcaption className="mt-2 text-center">Post</figcaption></figure><figure><img src={`/cards/${c.id}.png?size=story&${c.image.split('?')[1]}`} alt="Story size" className="w-full border border-line" /><figcaption className="mt-2 text-center">Story</figcaption></figure></div></Dialog>
            <Dialog open={open === 'back'} onClose={() => setOpen(null)} title="Send it back"><form className="space-y-5" onSubmit={(x) => { x.preventDefault(); step('return', note); }}><Area autoFocus label="What needs to change?" required rows={3} maxLength={300} value={note} onChange={(x) => setNote(x.target.value)} /><Button type="submit" className="w-full">Send it back</Button></form></Dialog>
        </HqLayout>
    );
}
