import { Area, Button, cx, Dialog, Field, Select, Tag, Tick } from '@/components/ui';
import { madeBy } from '@/components/site/types';
import HqLayout from '@/layouts/hq';
import { day, rand, useShared } from '@/lib/shared';
import { router, useForm } from '@inertiajs/react';
import { Check, Circle } from 'lucide-react';
import { useState } from 'react';

type Gate = { label: string; done: boolean };
type S = { id: number; code: string; name: string; problem: string; firstStep: string; href: string; delivery: 'us' | 'partner' | 'joint'; earns: boolean; lead: string | null; partner: number | null; duration: string | null; price: number | null; priceApproved: boolean; gate: Gate[]; ready: boolean; live: boolean };
type P = { id: number; name: string; field: string; summary: string; website: string | null; may_name: boolean; signed: string | null };

export default function Services({ services, partners }: { services: S[]; partners: P[] }) {
    const { me } = useShared();
    const can = !!me?.can.includes('catalogue.edit');
    const [tab, setTab] = useState<'services' | 'partners'>('services');
    const [open, setOpen] = useState<number | null>(null);
    const [partner, setPartner] = useState<P | 'new' | null>(null);
    const s = services.find((x) => x.id === open);
    return (
        <HqLayout title="Services and partners" lead="A service goes live when every check passes, so visitors never find a promise you cannot keep.">
            <div role="group" aria-label="Show" className="mb-5 flex gap-2">{([['services', `Services (${services.length})`], ['partners', `Partners (${partners.length})`]] as const).map(([k, l]) => <button key={k} type="button" aria-pressed={tab === k} onClick={() => setTab(k)} className={cx('min-h-11 rounded-ctl border-[1.5px] px-4 font-medium', tab === k ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}>{l}</button>)}</div>
            {tab === 'services' ? <ul className="panel divide-y divide-line">{services.map((x) => { const done = x.gate.filter((g) => g.done).length; return (
                <li key={x.id} className="grid items-center gap-x-6 gap-y-3 px-5 py-4 sm:px-6 lg:grid-cols-[1fr_220px_170px_auto]">
                    <div><h2 className="text-lg">{x.name}</h2><p className="text-sm text-muted">{x.problem}. {madeBy[x.delivery]}</p></div>
                    <p className="text-sm"><b className="block text-base">{x.price ? rand(x.price) : 'No price yet'}</b>{x.price ? (x.priceApproved ? 'Approved' : 'Waiting for approval') : 'Visitors see “fixed price, agreed first”'}</p>
                    <span>{x.live ? <Tag tone="good">Live</Tag> : x.ready ? <Tag tone="info">Ready to go live</Tag> : <span className="flex items-center gap-2.5 text-sm text-muted"><span className="h-2 w-16 overflow-hidden rounded-full bg-line" aria-hidden><span className="block h-full bg-b-green" style={{ width: `${(done / x.gate.length) * 100}%` }} /></span>{done} of {x.gate.length} checks</span>}</span>
                    <Button small kind="line" onClick={() => setOpen(x.id)}>{can ? 'Set up' : 'Details'}<span className="sr-only"> {x.name}</span></Button>
                </li>
            ); })}</ul> : (
                <div>
                    {partners.length > 0 && <ul className="panel mb-5 divide-y divide-line">{partners.map((p) => <li key={p.id} className="flex flex-wrap items-center gap-x-6 gap-y-3 px-5 py-4 sm:px-6"><div className="flex-1 basis-60"><h2 className="text-lg">{p.name}</h2><p className="text-sm text-muted">{p.field}. {p.signed ? `Signed ${day(p.signed)}` : 'No signed agreement yet'}</p></div>{p.signed && p.may_name ? <Tag tone="good">Shown to visitors</Tag> : <Tag>Private</Tag>}{can && <Button small kind="line" onClick={() => setPartner(p)}>Change<span className="sr-only"> {p.name}</span></Button>}</li>)}</ul>}
                    {!partners.length && <div className="panel mb-5 p-6"><h2 className="text-lg">Law, disputes and technical work need qualified partners</h2><p className="mt-1 max-w-2xl text-muted">Add a partner now. Visitors see them only after you record a signed agreement and their permission.</p></div>}
                    {can && <Button onClick={() => setPartner('new')}>Add a partner</Button>}
                </div>
            )}
            <Dialog open={!!s} onClose={() => setOpen(null)} title={s?.name ?? ''} wide>{s && <Setup key={`${s.id}-${s.live}-${s.ready}`} s={s} partners={partners} can={can} />}</Dialog>
            <Dialog open={!!partner} onClose={() => setPartner(null)} title={partner === 'new' ? 'Add a partner' : 'Change partner'}>{partner && <PartnerForm p={partner === 'new' ? null : partner} done={() => setPartner(null)} />}</Dialog>
        </HqLayout>
    );
}

function Setup({ s, partners, can }: { s: S; partners: P[]; can: boolean }) {
    const f = useForm({ lead: s.lead ?? '', partner: s.partner ?? ('' as number | ''), duration: s.duration ?? '', price: s.price?.toString() ?? '', approve: false });
    const [error, setError] = useState('');
    const live = () => router.post(`/hq/services/${s.id}/live`, {}, { preserveScroll: true, onError: (e) => setError(e.live ?? 'That did not work. Try again.') });
    return (
        <div className="grid gap-8 md:grid-cols-[1fr_270px]">
            <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.put(`/hq/services/${s.id}`, { preserveScroll: true, onSuccess: () => { f.setDefaults(); f.setData('approve', false); } }); }}>
                <p><b>{s.firstStep}</b> is the first paid step. {s.earns ? 'It can earn a referral reward.' : 'It never earns a referral reward.'}</p>
                <fieldset disabled={!can} className="space-y-5">
                    <Field label="Who leads it?" help="Visitors see this name." value={f.data.lead} onChange={(e) => f.setData('lead', e.target.value)} error={f.errors.lead} />
                    {s.delivery !== 'us' && <Select label="Partner" value={f.data.partner} onChange={(e) => f.setData('partner', e.target.value ? Number(e.target.value) : '')}><option value="">Not chosen yet</option>{partners.map((p) => <option key={p.id} value={p.id}>{p.name}{p.signed ? '' : ' (not signed)'}</option>)}</Select>}
                    <div className="grid gap-5 sm:grid-cols-2"><Field label="Price, excluding VAT" before="R" inputMode="decimal" value={f.data.price} onChange={(e) => f.setData('price', e.target.value.replace(/[^\d.]/g, ''))} error={f.errors.price} /><Field label="Time needed" placeholder="2 weeks" value={f.data.duration} onChange={(e) => f.setData('duration', e.target.value)} error={f.errors.duration} /></div>
                    {(!s.priceApproved || f.isDirty) && <Tick checked={f.data.approve} onChange={(e) => f.setData('approve', e.target.checked)}>I approve this price and time. Show them to visitors.</Tick>}
                </fieldset>
                {can && <Button type="submit" kind={s.ready && !s.live ? 'line' : 'main'} busy={f.processing} disabled={!f.isDirty}>Save</Button>}
            </form>
            <section className="h-fit bg-wash p-5"><h3 className="text-lg">Before it goes live</h3><ul className="mt-3 space-y-2.5">{s.gate.map((g) => <li key={g.label} className="flex gap-2.5">{g.done ? <Check size={20} className="mt-0.5 shrink-0 text-green" aria-label="Done" /> : <Circle size={18} className="mt-1 shrink-0 text-muted" aria-label="Still to do" />}<span className={g.done ? 'text-muted' : ''}>{g.label}</span></li>)}</ul>
                {error && <p role="alert" className="mt-4 font-medium text-red">{error}</p>}
                <div className="mt-5 grid gap-3">{can && (s.live ? <Button kind="line" onClick={live}>Hide from visitors</Button> : s.ready && <Button disabled={f.isDirty} onClick={live}>Put it live</Button>)}<a href={s.href} target="_blank" rel="noopener" className="btn btn-line">See the page</a></div>
            </section>
        </div>
    );
}

function PartnerForm({ p, done }: { p: P | null; done: () => void }) {
    const f = useForm({ name: p?.name ?? '', field: p?.field ?? '', summary: p?.summary ?? '', website: p?.website ?? '', signed: p?.signed ?? '', may_name: p?.may_name ?? false });
    return (
        <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); const o = { preserveScroll: true, onSuccess: done }; if (p) f.put(`/hq/partners/${p.id}`, o); else f.post('/hq/partners', o); }}>
            <Field label="Name" required value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} error={f.errors.name} />
            <Field label="What they do" required placeholder="Construction law" value={f.data.field} onChange={(e) => f.setData('field', e.target.value)} error={f.errors.field} />
            <Area label="Short description" required rows={3} maxLength={400} value={f.data.summary} onChange={(e) => f.setData('summary', e.target.value)} error={f.errors.summary} />
            <Field label="Website" optional type="url" placeholder="https://" value={f.data.website} onChange={(e) => f.setData('website', e.target.value)} error={f.errors.website} />
            <Field label="Agreement signed on" optional type="date" value={f.data.signed} onChange={(e) => f.setData('signed', e.target.value)} error={f.errors.signed} />
            <Tick checked={f.data.may_name} onChange={(e) => f.setData('may_name', e.target.checked)} error={f.errors.may_name}>They agreed in writing to be named on our website</Tick>
            <Button type="submit" busy={f.processing} className="w-full">Save partner</Button>
        </form>
    );
}
