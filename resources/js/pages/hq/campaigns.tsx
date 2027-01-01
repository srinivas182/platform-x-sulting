import { Brackets, Button, cx, Dialog, Empty, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, rand, useShared } from '@/lib/shared';
import { Link, router } from '@inertiajs/react';
import { Mail, MessageCircle } from 'lucide-react';
import { useState } from 'react';

export const campaignTone = { draft: 'plain', review: 'warn', approved: 'info', sending: 'info', sent: 'good', stopped: 'bad' } as const;
type C = { id: number; name: string; channel: 'email' | 'whatsapp'; status: keyof typeof campaignTone; when: string; people: number | null; sent: number | null; acted: number | null; money: number | null };
type R = { id: string; group: string; name: string; subject: string; body: string };
type Props = { campaigns: C[]; statuses: Record<string, string>; ready: R[]; reach: { email: number; whatsapp: number } };

export default function Campaigns({ campaigns, statuses, ready, reach }: Props) {
    const edit = !!useShared().me?.can.includes('campaigns.edit');
    const [pick, setPick] = useState(false);
    const waiting = campaigns.find((c) => c.status === 'review');
    return (
        <HqLayout title="Campaigns" lead="One message to people who agreed to hear from us." action={edit && <Button onClick={() => setPick(true)}>New campaign</Button>}>
            {waiting ? <div className="mb-7"><Brackets><section className="flex flex-wrap items-center justify-between gap-4 bg-white p-5 sm:p-6"><div className="min-w-0 flex-1 basis-60"><h2 className="text-xl">{waiting.name}</h2><p className="text-muted">Waiting for approval, for {waiting.people} people</p></div><Link className="btn btn-line" href={`/hq/campaigns/${waiting.id}`}>Open</Link></section></Brackets></div>
                : <p className="mb-7 rounded-ctl bg-blue-wash p-4">{reach.email === 1 ? 'One person' : `${reach.email} people`} agreed to emails and {reach.whatsapp === 1 ? 'one' : reach.whatsapp} to WhatsApp. Only they can say yes, on the website.</p>}
            {campaigns.length ? <ul className="panel divide-y divide-line">{campaigns.map((c) => <li key={c.id}><Link href={`/hq/campaigns/${c.id}`} className="flex flex-wrap items-center gap-x-6 gap-y-2 px-5 py-4 hover:bg-wash sm:px-6"><span className="hidden text-muted sm:block">{c.channel === 'email' ? <Mail size={20} aria-label="Email" /> : <MessageCircle size={20} aria-label="WhatsApp" />}</span><div className="min-w-0 flex-1 basis-52"><b>{c.name}</b><span className="block text-sm text-muted">{day(c.when)}</span></div>{c.sent !== null && <p className="text-sm sm:basis-72">{c.sent} sent, {c.acted} {c.channel === 'email' ? 'clicked' : 'arrived'}{!!c.money && <>, <b>{rand(c.money)}</b> received</>}</p>}<span className="sm:w-40 sm:text-right"><Tag tone={campaignTone[c.status]}>{statuses[c.status]}</Tag></span></Link></li>)}</ul> : <Empty title="No campaigns yet" action={edit && <Button kind="line" onClick={() => setPick(true)}>Choose a ready one</Button>}>Start from a draft we wrote, and change the words until they sound like you.</Empty>}
            <Dialog open={pick} onClose={() => setPick(false)} title="Start from a draft" wide><Pick ready={ready} /></Dialog>
        </HqLayout>
    );
}

function Pick({ ready }: { ready: R[] }) {
    const groups = [...new Set(ready.map((r) => r.group))];
    const [g, setG] = useState(groups[0]);
    const go = (d: Record<string, string>) => router.post('/hq/campaigns', d);
    return <div><div role="group" aria-label="Kind" className="mb-4 flex flex-wrap gap-2">{groups.map((x) => <button key={x} type="button" aria-pressed={g === x} onClick={() => setG(x)} className={cx('min-h-11 rounded-ctl border-[1.5px] px-4 font-medium', g === x ? 'border-navy bg-navy text-white' : 'border-field hover:border-navy')}>{x}</button>)}</div>
        <ul className="max-h-[46dvh] divide-y divide-line overflow-y-auto border-y border-line">{ready.filter((r) => r.group === g).map((r) => <li key={r.id}><button type="button" onClick={() => go({ ready: r.id })} className="block w-full px-2 py-3.5 text-left hover:bg-wash"><b>{r.name}</b><span className="block text-muted">“{r.subject.replace('{company}', 'your company').replace('{name}', 'Nomsa')}”</span></button></li>)}</ul>
        <div className="mt-5 flex flex-wrap gap-3"><Button kind="line" onClick={() => go({})}>Empty email</Button><Button kind="line" onClick={() => go({ channel: 'whatsapp' })}>WhatsApp message</Button></div></div>;
}
