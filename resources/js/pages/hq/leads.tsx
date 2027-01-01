import { dueText, initials, type Lead, type Opt, Score } from '@/components/crm';
import { Area, Button, cx, Dialog, Empty, Field, Select, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { rand, useShared } from '@/lib/shared';
import { Link, router, useForm } from '@inertiajs/react';
import { LayoutGrid, List, Search } from 'lucide-react';
import { useEffect, useState } from 'react';

type Props = { leads: Lead[]; more: boolean; filters: { q?: string; owner?: string; show?: string; view?: string }; stages: Record<string, string>; owners: Opt[]; services: Opt[] };

export default function Leads({ leads: given, more, filters, stages, owners, services }: Props) {
    const { me } = useShared();
    const edit = !!me?.can.includes('leads.edit');
    const [leads, setLeads] = useState(given);
    useEffect(() => setLeads(given), [given]);
    const [add, setAdd] = useState(false);
    const [lose, setLose] = useState<Lead | null>(null);
    const [over, setOver] = useState<string | null>(null);
    const [q, setQ] = useState(filters.q ?? '');
    const closed = filters.show === 'closed';
    const view = filters.view === 'list' || closed ? 'list' : 'board';
    const go = (p: Partial<Props['filters']>) => router.get('/hq/leads', Object.fromEntries(Object.entries({ ...filters, q, ...p }).filter(([, v]) => v)) as Record<string, string>, { preserveState: true, preserveScroll: true });
    const move = (l: Lead, stage: string) => {
        if (stage === l.stage) return;
        if (stage === 'lost') { setLose(l); return; }
        const was = leads;
        setLeads(leads.map((x) => (x.id === l.id ? { ...x, stage, days: 0, stuck: false } : x)));
        router.put(`/hq/leads/${l.id}/stage`, { stage }, { preserveScroll: true, preserveState: true, onError: () => setLeads(was) });
    };
    const any = filters.q || filters.owner || filters.show;
    return (
        <HqLayout title="Leads" lead="Everyone who may become a client, with the strongest first." action={edit && <Button onClick={() => setAdd(true)}>Add a lead</Button>}>
            <div className="mb-5 flex flex-wrap items-end gap-3">
                <form role="search" className="relative min-w-0 flex-1 basis-full sm:basis-60" onSubmit={(e) => { e.preventDefault(); go({}); }}><Search size={18} className="absolute top-3.5 left-3.5 text-muted" aria-hidden /><input aria-label="Find a lead" placeholder="Name, company, email or phone" value={q} onChange={(e) => setQ(e.target.value)} className="field pl-10" /></form>
                <select aria-label="Owner" className="field flex-1 basis-36 sm:w-auto! sm:flex-none" value={filters.owner ?? ''} onChange={(e) => go({ owner: e.target.value })}><option value="">Everyone’s</option><option value="me">Mine</option><option value="none">Nobody’s yet</option>{owners.filter((o) => o.id !== me?.id).map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}</select>
                <select aria-label="Which leads" className="field flex-1 basis-36 sm:w-auto! sm:flex-none" value={filters.show ?? ''} onChange={(e) => go({ show: e.target.value })}><option value="">All open leads</option><option value="hot">Hot</option><option value="late">Late</option><option value="idle">Nothing planned</option><option value="closed">Won and lost</option></select>
                {!closed && <div role="group" aria-label="View" className="hidden gap-1 lg:flex">{([['board', LayoutGrid, 'Board'], ['list', List, 'List']] as const).map(([k, I, l]) => <button key={k} type="button" aria-pressed={view === k} aria-label={l} onClick={() => go({ view: k })} className={cx('grid size-11 place-items-center rounded-ctl', view === k ? 'bg-navy text-white' : 'border-[1.5px] border-field bg-white')}><I size={19} /></button>)}</div>}
            </div>
            {!leads.length ? <Empty title={any ? 'Nothing matches' : 'No leads yet'} action={any && <Link href="/hq/leads" className="btn btn-line">Show all open leads</Link>}>{any ? 'Try fewer filters.' : 'Every message, free check and booked call on the website arrives here by itself.'}</Empty> : view === 'board' ? (
                <>
                    <div className="hidden gap-3 lg:grid lg:grid-cols-5">{Object.entries(stages).map(([k, l]) => { const mine = leads.filter((x) => x.stage === k); const sum = mine.reduce((a, x) => a + (x.value ?? 0), 0); return (
                        <section key={k} aria-label={l} onDragOver={(e) => { if (edit) { e.preventDefault(); setOver(k); } }} onDragLeave={() => setOver(null)} onDrop={(e) => { e.preventDefault(); setOver(null); const x = leads.find((y) => String(y.id) === e.dataTransfer.getData('text/plain')); if (x) move(x, k); }} className={cx('min-h-96 rounded-box p-2', over === k ? 'bg-blue-wash outline-2 outline-b-blue' : 'bg-[#e6ebf3]')}>
                            <h2 className="flex items-baseline justify-between px-1.5 pt-1 pb-2.5 text-base">{l}<span className="font-sans text-sm font-normal text-muted">{mine.length}{sum > 0 && `, ${rand(sum)}`}</span></h2>
                            <ul className="space-y-2">{mine.map((x) => <li key={x.id} draggable={edit} onDragStart={(e) => e.dataTransfer.setData('text/plain', String(x.id))} className={cx('rounded-ctl border border-line bg-white p-3', edit && 'cursor-grab')}><Card x={x} />{edit && <Move x={x} stages={stages} move={move} />}</li>)}</ul>
                        </section>
                    ); })}</div>
                    <Rows leads={leads} stages={stages} edit={edit} move={move} className="lg:hidden" />
                </>
            ) : <Rows leads={leads} stages={stages} edit={edit && !closed} move={move} />}
            {more && <p className="mt-4 text-muted">Showing the first 400. Use the filters to find the rest.</p>}
            <Dialog open={add} onClose={() => setAdd(false)} title="Add a lead"><AddLead services={services} /></Dialog>
            <Dialog open={!!lose} onClose={() => setLose(null)} title={lose ? `Mark ${lose.name} as lost?` : ''}>{lose && <LoseLead id={lose.id} done={() => setLose(null)} />}</Dialog>
        </HqLayout>
    );
}

function Card({ x }: { x: Lead }) {
    return (
        <>
            <Link href={`/hq/leads/${x.id}`} className="block font-semibold text-navy hover:underline">{x.name}</Link>
            {x.company && <p className="truncate text-sm">{x.company}</p>}
            <p className="text-sm text-muted">{x.service ?? 'Service not chosen'}{x.value !== null && `, ${rand(x.value)}`}</p>
            <div className="mt-2 flex flex-wrap items-center gap-1.5"><Score score={x.score} h={x.heat} />{x.stuck && <Tag tone="warn">{x.days} days here</Tag>}{x.public && <Tag>Public sector</Tag>}</div>
            <p className={cx('mt-2 text-sm', x.next?.late ? 'font-medium text-red' : 'text-muted')}>{x.next ? `${x.next.body}. ${dueText(x.next.due, x.next.late)}` : x.hasCall ? 'Call booked' : 'Nothing planned'}</p>
        </>
    );
}

function Move({ x, stages, move }: { x: Lead; stages: Record<string, string>; move: (l: Lead, s: string) => void }) {
    return <div className="mt-2.5 flex items-center justify-between gap-2 border-t border-line pt-2"><select aria-label={`Move ${x.name} to`} value={x.stage} onChange={(e) => move(x, e.target.value)} className="min-h-10 min-w-0 flex-1 rounded-ctl border border-field bg-white px-2 text-sm">{Object.entries({ ...stages, won: 'Won', lost: 'Lost' }).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select><span title={x.owner ?? 'Nobody owns this yet'} className={cx('grid size-8 shrink-0 place-items-center rounded-full text-xs font-semibold', x.owner ? 'bg-navy text-white' : 'border border-dashed border-field text-muted')}>{x.owner ? initials(x.owner) : '?'}<span className="sr-only">{x.owner ? `Owner: ${x.owner}` : 'No owner'}</span></span></div>;
}

function Rows({ leads, stages, edit, move, className }: { leads: Lead[]; stages: Record<string, string>; edit: boolean; move: (l: Lead, s: string) => void; className?: string }) {
    return <ul className={cx('panel divide-y divide-line', className)}>{leads.map((x) => <li key={x.id} className="grid gap-x-6 gap-y-2 px-4 py-4 sm:px-6 md:grid-cols-[1fr_1fr_190px] md:items-center"><div className="min-w-0"><Link href={`/hq/leads/${x.id}`} className="font-semibold text-navy hover:underline">{x.name}{x.company && `, ${x.company}`}</Link><p className="text-sm text-muted">{x.service ?? 'Service not chosen'}{x.value !== null && `, ${rand(x.value)}`}. {x.owner ?? 'Nobody owns this yet'}</p></div><div className="min-w-0"><span className="flex flex-wrap gap-1.5"><Score score={x.score} h={x.heat} />{x.stuck && <Tag tone="warn">{x.days} days here</Tag>}{x.public && <Tag>Public sector</Tag>}{!edit && <Tag tone={x.stage === 'won' ? 'good' : 'plain'}>{stages[x.stage]}</Tag>}</span>{edit && <p className={cx('mt-1 text-sm', x.next?.late ? 'font-medium text-red' : 'text-muted')}>{x.next ? `${x.next.body}. ${dueText(x.next.due, x.next.late)}` : x.hasCall ? 'Call booked' : 'Nothing planned'}</p>}</div>{edit && <select aria-label={`Move ${x.name} to`} value={x.stage} onChange={(e) => move(x, e.target.value)} className="field">{Object.entries({ ...stages, won: 'Won', lost: 'Lost' }).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>}</li>)}</ul>;
}

export function LoseLead({ id, done }: { id: number; done: () => void }) {
    const f = useForm({ stage: 'lost', reason: '' });
    return <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.put(`/hq/leads/${id}/stage`, { preserveScroll: true, onSuccess: done }); }}><Area autoFocus label="Why did it not work out?" help="Reasons add up. They show what to change." required rows={3} maxLength={200} value={f.data.reason} onChange={(e) => f.setData('reason', e.target.value)} error={f.errors.reason} /><Button type="submit" kind="risk" busy={f.processing} className="w-full">Mark as lost</Button></form>;
}

function AddLead({ services }: { services: Opt[] }) {
    const f = useForm({ name: '', email: '', phone: '', company: '', service_id: '', how: '' });
    return (
        <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post('/hq/leads'); }}>
            <Field autoFocus label="Name" required value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} error={f.errors.name} />
            <div className="grid gap-5 sm:grid-cols-2"><Field label="Email" type="email" value={f.data.email} onChange={(e) => f.setData('email', e.target.value)} error={f.errors.email} /><Field label="Phone" type="tel" value={f.data.phone} onChange={(e) => f.setData('phone', e.target.value)} error={f.errors.phone} /></div>
            <Field label="Company" optional value={f.data.company} onChange={(e) => f.setData('company', e.target.value)} error={f.errors.company} />
            <Select label="What do they need?" optional value={f.data.service_id} onChange={(e) => f.setData('service_id', e.target.value)}><option value="">Not sure yet</option>{services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select>
            <Field label="How did you meet?" required placeholder="Met at the Durban builders’ breakfast" value={f.data.how} onChange={(e) => f.setData('how', e.target.value)} error={f.errors.how} />
            <Button type="submit" busy={f.processing} className="w-full">Add this lead</Button>
        </form>
    );
}
