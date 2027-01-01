import { Area, Brackets, Button, ButtonLink, cx, Dialog, Empty, Field, Select, Tag, Tick } from '@/components/ui';
import PortalLayout from '@/layouts/portal';
import { day, rand } from '@/lib/shared';
import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

export type AgentLead = { id: number; name: string; company: string | null; service: string | null; stage: string; open: boolean; next: { body: string; due: string | null; late: boolean } | null };
type Props = { leads: AgentLead[]; stages: Record<string, string>; claims: { id: number; company: string; status: 'open' | 'given' | 'refused'; note: string | null; when: string }[]; services: { id: number; name: string }[]; permission: Record<string, string>; target: { goal: number; so: number } | null };

export default function Agent({ leads, stages, claims, services, permission, target }: Props) {
    const [add, setAdd] = useState(false);
    const [stage, setStage] = useState('');
    const open = leads.filter((l) => l.open);
    const shown = (stage ? leads.filter((l) => l.stage === stage) : open).sort((a, b) => Number(!!b.next?.late) - Number(!!a.next?.late) || Number(!a.next) - Number(!b.next) || (a.next?.due ?? '').localeCompare(b.next?.due ?? ''));
    const first = open.find((l) => l.next?.late) ?? open.find((l) => !l.next && ['new', 'contacted', 'qualified'].includes(l.stage));
    return (
        <PortalLayout title="My leads" lead={open.length === 1 ? 'One open lead' : `${open.length} open leads`} head={<div className="flex flex-wrap gap-3"><Button onClick={() => setAdd(true)}>Add a lead</Button><span className="light"><ButtonLink kind="line" href="/portal/earnings">My earnings</ButtonLink></span><span className="light"><ButtonLink kind="line" href="/portal/share">Cards to share</ButtonLink></span></div>}>
            {first && <div className="mb-7"><Brackets><section className="flex flex-wrap items-center justify-between gap-4 bg-white p-5 sm:p-6"><div className="min-w-0 flex-1 basis-60"><h2 className="text-xl">{first.next ? `${first.name} is waiting` : `Plan the next step for ${first.name}`}</h2><p className="mt-1">{first.next ? `${first.next.body}. This was due ${day(first.next.due!)}.` : 'Nothing is planned. A lead without a next step goes cold.'}</p></div><ButtonLink kind="line" href={`/portal/agent/leads/${first.id}`}>Open</ButtonLink></section></Brackets></div>}
            {target && <section className="panel mb-7 p-5 sm:p-6"><div className="flex flex-wrap justify-between gap-2"><h2 className="text-lg">This month</h2><p>{rand(target.so)} of {rand(target.goal)} paid by your clients</p></div><div role="progressbar" aria-label="Your target this month" aria-valuemin={0} aria-valuemax={100} aria-valuenow={Math.max(0, Math.min(100, Math.round((target.so / target.goal) * 100)))} className="mt-3 h-2.5 overflow-hidden rounded-full bg-line"><div className="h-full rounded-full bg-b-green" style={{ width: `${Math.max(0, Math.min(100, (target.so / target.goal) * 100))}%` }} /></div></section>}
            {claims.some((c) => c.status === 'open' || c.note) && <section className="panel mb-7 p-5 sm:p-6"><h2 className="text-lg">Companies we may already know</h2><ul className="mt-2 divide-y divide-line">{claims.map((c) => <li key={c.id} className="flex flex-wrap items-center justify-between gap-3 py-3"><div className="min-w-0 flex-1 basis-52"><b>{c.company}</b><p className="text-sm text-muted">{c.note ?? 'Our team is deciding. Please do not contact them yet.'}</p></div><Tag tone={c.status === 'given' ? 'good' : c.status === 'open' ? 'warn' : 'plain'}>{{ open: 'Waiting', given: 'Yours', refused: 'Not yours' }[c.status]}</Tag></li>)}</ul></section>}
            <div role="group" aria-label="Stage" className="mb-4 flex flex-wrap gap-2">{[['', `Open (${open.length})`], ...Object.entries(stages).map(([k, n]) => [k, `${n} (${leads.filter((l) => l.stage === k).length})`]).filter(([k]) => leads.some((l) => l.stage === k))].map(([k, n]) => <button key={k} type="button" aria-pressed={stage === k} onClick={() => setStage(k)} className={cx('min-h-11 rounded-ctl border-[1.5px] px-4 font-medium', stage === k ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}>{n}</button>)}</div>
            {shown.length ? <ul className="panel divide-y divide-line">{shown.map((l) => <li key={l.id}><Link href={`/portal/agent/leads/${l.id}`} className="flex flex-wrap items-center gap-x-6 gap-y-2 px-5 py-4 hover:bg-wash sm:px-6"><div className="min-w-0 flex-1 basis-52"><b>{l.name}</b><span className="block text-sm text-muted">{[l.company, l.service].filter(Boolean).join(', ')}</span></div><p className={cx('min-w-0 flex-1 basis-52 text-sm', l.next?.late && 'font-medium text-red')}>{l.next ? `${l.next.late ? 'Late: ' : ''}${l.next.body}${l.next.due ? `, ${day(l.next.due)}` : ''}` : l.open ? 'Nothing planned' : ''}</p><span className="sm:w-24 sm:text-right"><Tag tone={l.stage === 'won' ? 'good' : l.stage === 'proposal' ? 'info' : 'plain'}>{stages[l.stage]}</Tag></span></Link></li>)}</ul> : <Empty title="No leads here yet">Add someone who agreed to hear from us, or share a card. A lead from your own card comes straight to this page.</Empty>}
            <Dialog open={add} onClose={() => setAdd(false)} title="Add a lead"><Add services={services} permission={permission} done={() => setAdd(false)} /></Dialog>
        </PortalLayout>
    );
}

function Add({ services, permission, done }: Pick<Props, 'services' | 'permission'> & { done: () => void }) {
    const f = useForm({ name: '', company: '', phone: '', email: '', service_id: '', note: '', permission: '', told: false, own: false });
    const t = (k: 'name' | 'company' | 'phone' | 'email') => ({ value: f.data[k], onChange: (e: { target: { value: string } }) => f.setData(k, e.target.value), error: f.errors[k] });
    return <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); f.post('/portal/agent/leads', { onSuccess: done }); }}>
        <div className="grid gap-4 sm:grid-cols-2"><Field label="Name" required maxLength={120} {...t('name')} /><Field label="Company" required maxLength={160} {...t('company')} /><Field label="Phone" type="tel" {...t('phone')} /><Field label="Email" type="email" {...t('email')} /></div>
        <Area label="What worries them?" rows={3} maxLength={2000} value={f.data.note} onChange={(e) => f.setData('note', e.target.value)} error={f.errors.note} />
        {services.length > 0 && <Select label="Which service fits?" optional value={f.data.service_id} onChange={(e) => f.setData('service_id', e.target.value)}><option value="">Not sure yet</option>{services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select>}
        <Select label="How did you get permission?" required value={f.data.permission} onChange={(e) => f.setData('permission', e.target.value)} error={f.errors.permission}><option value="" disabled>Choose one</option>{Object.entries(permission).map(([k, n]) => <option key={k} value={k}>{n}</option>)}</Select>
        <Tick checked={f.data.told} onChange={(e) => f.setData('told', e.target.checked)} error={f.errors.told}>They know that I am adding them</Tick>
        <Tick checked={f.data.own} onChange={(e) => f.setData('own', e.target.checked)} error={f.errors.own}>Neither I nor my household works for or owns part of this company, and it is not a public body</Tick>
        <Button type="submit" busy={f.processing} className="w-full">Add this lead</Button>
    </form>;
}
