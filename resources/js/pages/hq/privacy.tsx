import { Area, Brackets, Button, Dialog, Empty, Field, Select, Tag } from '@/components/ui';
import { Tabs } from '@/components/work';
import HqLayout from '@/layouts/hq';
import { day, useShared } from '@/lib/shared';
import { Link, useForm, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';

type R = { id: number; reference: string; name: string; kind: string; known: boolean; status: string; due: string; left: number; done: string | null };
type Props = { show: string; kinds: Record<string, string>; months: number; requests: R[]; open: number };

export default function Privacy({ show, kinds, months, requests, open }: Props) {
    const q = new URLSearchParams(usePage().url.split('?')[1] ?? '');
    const [add, setAdd] = useState(q.has('new'));
    const edit = !!useShared().me?.can.includes('settings.edit');
    const time = (r: R) => (r.left < 0 ? `${-r.left} ${r.left === -1 ? 'day' : 'days'} late` : r.left === 0 ? 'Due today' : `${r.left} ${r.left === 1 ? 'day' : 'days'} left`);
    return (
        <HqLayout title="Privacy requests" lead="People may see, correct or delete what we hold about them. Answer within 30 days." action={<Button kind={requests.length && show === 'open' ? 'line' : 'main'} onClick={() => setAdd(true)}>Write down a request</Button>}>
            <Tabs label="Requests" base="/hq/privacy" first="open" now={show} tabs={[['open', 'Open', open], ['done', 'Finished']]} />
            {requests.length ? <ul className="space-y-4">{requests.map((r, n) => { const card = <Link href={`/hq/privacy/${r.id}`} className="group flex flex-wrap items-center gap-x-4 gap-y-2 bg-white p-5"><span className="min-w-0 flex-1 basis-60"><b className="font-display text-lg text-navy group-hover:underline">{r.kind}</b><span className="block text-muted">{r.name}, <span className="whitespace-nowrap">{r.reference}</span></span>{show === 'open' && !r.known && <span className="mt-1 block text-sm">Waiting for them to confirm by email</span>}</span>{show === 'open' ? <Tag tone={r.left < 0 ? 'bad' : r.left <= 7 ? 'warn' : 'plain'}>{time(r)}</Tag> : <Tag tone={r.status === 'done' ? 'good' : 'warn'}>{r.status === 'done' ? `Done ${r.done ? day(r.done) : ''}` : 'Refused'}</Tag>}<ChevronRight size={20} className="shrink-0 text-muted" aria-hidden /></Link>; return <li key={r.id}>{n === 0 && show === 'open' ? <Brackets>{card}</Brackets> : <div className="panel overflow-hidden">{card}</div>}</li>; })}</ul> : <Empty title={show === 'open' ? 'No open requests' : 'Nothing finished yet'}>People can ask on the website, at “Your information” at the bottom of each page.</Empty>}
            <p className="mt-6 text-sm text-muted">{months > 0 ? `Contacts we have not heard from for ${months} months are deleted by themselves.` : 'Old contacts are not deleted by themselves.'} {edit && <Link className="link" href="/hq/settings">Change this in settings</Link>}</p>
            <Dialog open={add} onClose={() => setAdd(false)} title="Write down a request"><New kinds={kinds} person={q.get('person')} name={q.get('name') ?? ''} /></Dialog>
        </HqLayout>
    );
}

function New({ kinds, person, name }: { kinds: Record<string, string>; person: string | null; name: string }) {
    const f = useForm({ name, email: '', person_id: person, kind: 'see', details: '', checked_how: '' });
    return <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); f.post('/hq/privacy'); }}><Select label="What do they want?" value={f.data.kind} onChange={(e) => f.setData('kind', e.target.value)} error={f.errors.kind}>{Object.entries(kinds).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select><Field label="Name" required value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} error={f.errors.name} /><Field label="Email" type="email" optional={!!person} help="Our answer goes here." value={f.data.email} onChange={(e) => f.setData('email', e.target.value)} error={f.errors.email} /><Field label="How do you know it is them?" help="For example: I phoned the number we have on file." required value={f.data.checked_how} onChange={(e) => f.setData('checked_how', e.target.value)} error={f.errors.checked_how} /><Area label="Details" optional rows={3} value={f.data.details} onChange={(e) => f.setData('details', e.target.value)} error={f.errors.details} /><Button type="submit" busy={f.processing} className="w-full">Open the request</Button></form>;
}
