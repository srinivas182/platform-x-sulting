import { Area, Brackets, Button, Dialog, Field, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, dayTime } from '@/lib/shared';
import { Link, useForm, usePage } from '@inertiajs/react';
import { Check, FileText } from 'lucide-react';
import { useState } from 'react';

type Ask = { id: number; reference: string; kind: 'see' | 'correct' | 'delete' | 'object'; title: string; name: string; email: string | null; details: string | null; status: string; outcome: string | null; checked_how: string | null; done_by: string | null; confirmed: string | null; known: boolean; due: string; done: string | null; until: string | null };
type Props = { ask: Ask; found: { group: string; n: number }[]; people: { id: number; name: string }[]; waits: string[]; stays: string[] };

export default function PrivacyOne({ ask: a, found, people, waits, stays }: Props) {
    const [dialog, setDialog] = useState<'refuse' | 'erase' | 'finish' | null>(null);
    const error = (usePage().props.errors as Record<string, string>).ask;
    const open = a.status === 'open';
    const now = { see: 'Read the file first. It also holds notes our team wrote. Then let them download it.', correct: 'Open their record, correct it, then finish here.', object: 'Marketing stopped as soon as they confirmed. Decide with your lawyer about anything else.', delete: waits.length ? 'This cannot happen yet.' : 'Check what goes and what stays. It cannot be undone.' }[a.kind];
    return (
        <HqLayout title={a.title} lead={<><Link className="link" href="/hq/privacy">Privacy requests</Link>. {a.name}, {a.reference}</>} action={open ? <Tag tone="warn">Answer by {day(a.due)}</Tag> : <Tag tone={a.status === 'done' ? 'good' : 'warn'}>{a.status === 'done' ? 'Done' : 'Refused'}</Tag>}>
            <div className="grid items-start gap-6 xl:grid-cols-[1fr_340px]">
                <div className="min-w-0 space-y-6">
                    {open ? <Brackets><section className="bg-white p-5 sm:p-7"><h2 className="text-xl">{a.known ? 'Next step' : 'Wait for their confirmation'}</h2><p className="mt-2">{a.known ? now : 'We sent them a link. Nothing can be shown or deleted before they open it, because anyone can type an address.'}</p>{waits.length > 0 && <ul className="mt-3 list-disc space-y-1 pl-5">{waits.map((w) => <li key={w}>{w}</li>)}</ul>}{error && <p role="alert" className="mt-3 font-medium text-red">{error}</p>}
                        {a.known && <div className="mt-5 flex flex-wrap gap-3">{a.kind === 'see' && <><a className="btn btn-line" href={`/hq/privacy/${a.id}/copy.pdf`}><FileText size={18} aria-hidden />Read the file</a><Button onClick={() => setDialog('finish')}>Let them download it</Button></>}{(a.kind === 'correct' || a.kind === 'object') && <><>{people.map((p) => <Link key={p.id} className="btn btn-line" href={`/hq/clients/people/${p.id}`}>Open {p.name}</Link>)}</><Button onClick={() => setDialog('finish')}>Finish</Button></>}{a.kind === 'delete' && !waits.length && <Button kind="risk" onClick={() => setDialog('erase')}>Delete their information</Button>}</div>}
                        <button type="button" className="link mt-4 min-h-11" onClick={() => setDialog('refuse')}>Refuse this request</button></section></Brackets> : <section className="panel p-5 sm:p-6"><h2 className="text-xl">Our answer</h2><p className="mt-2 whitespace-pre-line">{a.outcome}</p><p className="mt-3 text-sm text-muted">{a.done && dayTime(a.done)}, by {a.done_by}{a.until && `. They can download it until ${day(a.until)}`}</p></section>}
                    {open && <section className="panel p-5 sm:p-6"><h2 className="text-xl">What we hold</h2>{found.length ? <dl className="mt-3 divide-y divide-line">{found.map((f) => <div key={f.group} className="flex justify-between gap-4 py-2.5"><dt>{f.group}</dt><dd className="font-semibold tabular-nums">{f.n}</dd></div>)}</dl> : <p className="mt-2 text-muted">We found nothing for this address. Ask if they used another one, then finish or refuse with that reason.</p>}</section>}
                    {stays.length > 0 && <section className="panel p-5 sm:p-6"><h2 className="text-xl">What stays, and why</h2><ul className="mt-3 list-disc space-y-2 pl-5">{stays.map((s) => <li key={s}>{s}</li>)}</ul></section>}
                </div>
                <section className="panel p-5 sm:p-6"><h2 className="text-lg">The request</h2><dl className="mt-3 space-y-3">{([['Email', a.email], ['They wrote', a.details], ['How we know it is them', a.confirmed ? `They opened the link in their email on ${dayTime(a.confirmed)}` : a.checked_how]] as const).filter(([, v]) => v).map(([k, v]) => <div key={k}><dt className="text-sm text-muted">{k}</dt><dd className="break-words whitespace-pre-line">{v}</dd></div>)}</dl>{a.known && open && <p className="mt-4 flex gap-2 text-green"><Check size={20} aria-hidden />It is really them</p>}</section>
            </div>
            <Dialog open={dialog === 'refuse'} onClose={() => setDialog(null)} title="Refuse this request"><Answer id={a.id} refuse done={() => setDialog(null)} /></Dialog>
            <Dialog open={dialog === 'finish'} onClose={() => setDialog(null)} title={a.kind === 'see' ? 'Let them download it' : 'Finish'}><Answer id={a.id} see={a.kind === 'see'} done={() => setDialog(null)} /></Dialog>
            <Dialog open={dialog === 'erase'} onClose={() => setDialog(null)} title="Delete their information"><Erase a={a} done={() => setDialog(null)} /></Dialog>
        </HqLayout>
    );
}

function Answer({ id, refuse = false, see, done }: { id: number; refuse?: boolean; see?: boolean; done: () => void }) {
    const f = useForm({ refuse, outcome: '' });
    return <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post(`/hq/privacy/${id}/finish`, { onSuccess: done }); }}><p>{refuse ? 'The law allows this only for a good reason. Ask your lawyer if you are not sure.' : see ? 'They get an email with a private link. It works for seven days.' : 'They get an email that it is done.'}</p>{!see && <Area label={refuse ? 'Reason' : 'What we did'} optional={!refuse} help="The person reads this." rows={4} maxLength={500} value={f.data.outcome} onChange={(e) => f.setData('outcome', e.target.value)} error={f.errors.outcome} />}<Button type="submit" kind={refuse ? 'risk' : 'main'} busy={f.processing} className="w-full">{refuse ? 'Refuse and tell them' : see ? 'Send them the link' : 'Finish and tell them'}</Button></form>;
}

function Erase({ a, done }: { a: Ask; done: () => void }) {
    const f = useForm({ sure: '', password: '' });
    const bad = f.errors as Record<string, string>;
    return <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post(`/hq/privacy/${a.id}/erase`, { onSuccess: done, onError: () => f.reset('password') }); }}><p>This deletes what we hold about {a.name}. Nobody can bring it back.</p><Field label={`Type ${a.reference}`} autoComplete="off" value={f.data.sure} onChange={(e) => f.setData('sure', e.target.value.toUpperCase())} error={f.errors.sure} /><Field label="Your password" type="password" autoComplete="current-password" value={f.data.password} onChange={(e) => f.setData('password', e.target.value)} error={f.errors.password} />{bad.erase && <p role="alert" className="font-medium text-red">{bad.erase}</p>}<Button type="submit" kind="risk" busy={f.processing} className="w-full">Delete for good</Button></form>;
}
