import { Brackets, Button, ButtonLink, Dialog, Empty, Field, Select, Tag, Tick } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, dayTime } from '@/lib/shared';
import { router, useForm } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import { useEffect, useState } from 'react';

type Key = { id: number; name: string; start: string; rights: string[]; expires: string; works: boolean; soon: boolean; used: string | null; by: string };
type Sent = { id: number; event: string; status: string; answer: string | null; tries: number; next: string | null; when: string };
type Hook = { id: number; name: string; url: string; events: string[]; paused: boolean; why: string | null; recent: Sent[] };
type Names = Record<string, string>;
type Made = { what: 'key' | 'hook'; name: string; secret: string } | null;
type Props = { rights: Names; events: Names; address: string; made: Made; keys: Key[]; hooks: Hook[] };
type Ask = { kind: 'key' | 'hook'; id: number; name: string } | null;

export default function Outside({ rights, events, address, made, keys, hooks }: Props) {
    const [add, setAdd] = useState<'key' | 'hook' | null>(null);
    const [end, setEnd] = useState<Ask>(null);
    const [secret, setSecret] = useState<Made>(made);
    useEffect(() => { if (made) { setAdd(null); setSecret(made); } }, [made]);
    const keep = { preserveScroll: true };
    return (
        <HqLayout title="Outside systems" lead="Let another system read from us, add leads, or hear when something happens. No key can change money, approvals or commission." action={<ButtonLink kind="line" href="/hq/outside/guide">Guide for developers</ButtonLink>}>
            <Brackets><section className="bg-white p-5 sm:p-7"><div className="flex flex-wrap items-center justify-between gap-4"><div><h2 className="text-xl">Keys</h2><p className="text-muted">A key lets one system in. Give each system its own.</p></div><Button onClick={() => setAdd('key')}>Make a key</Button></div>
                {keys.length ? <ul className="mt-4 divide-y divide-line border-t border-line">{keys.map((k) => <li key={k.id} className="flex flex-wrap items-start gap-x-6 gap-y-3 py-4"><div className="min-w-0 flex-1 basis-64"><div className="flex flex-wrap items-center gap-3"><h3 className="text-lg">{k.name}</h3>{!k.works ? <Tag tone="bad">Ended on {day(k.expires)}</Tag> : k.soon ? <Tag tone="warn">Ends on {day(k.expires)}</Tag> : <Tag tone="good">Works until {day(k.expires)}</Tag>}</div><p>{k.rights.map((r) => rights[r]).join(', ')}</p><p className="text-sm text-muted">Starts with {k.start}. {k.used ? `Last used ${dayTime(k.used)}` : 'Never used'}. Made by {k.by}</p></div><Button small kind="line" onClick={() => setEnd({ kind: 'key', id: k.id, name: k.name })}>End it<span className="sr-only">: {k.name}</span></Button></li>)}</ul> : <p className="mt-4 border-t border-line pt-4 text-muted">No keys yet. Nothing outside can reach your data.</p>}
                <p className="mt-4 text-sm text-muted">Address: <span className="break-all">{address}</span></p></section></Brackets>
            <section className="mt-8"><div className="mb-4 flex flex-wrap items-center justify-between gap-4"><div><h2 className="text-xl">Messages to other systems</h2><p className="text-muted">We tell them that something happened. They read the details with their key.</p></div><Button kind="line" onClick={() => setAdd('hook')}>Add a system</Button></div>
                {hooks.length ? <ul className="space-y-5">{hooks.map((h) => <li key={h.id} className="panel p-5 sm:p-6"><div className="flex flex-wrap items-center gap-3"><h3 className="text-lg">{h.name}</h3><Tag tone={h.paused ? 'warn' : 'good'}>{h.paused ? 'Paused' : 'On'}</Tag></div><p className="text-sm break-all text-muted">{h.url}</p>{h.why && <p className="mt-1">{h.why}.</p>}<p className="mt-2">{h.events.map((e) => events[e]).join(', ')}</p>
                    {h.recent.length > 0 && <details className="mt-2"><summary className="inline-flex min-h-11 cursor-pointer items-center font-medium text-blue">Last messages</summary><ul className="divide-y divide-line border-t border-line">{h.recent.map((d) => <li key={d.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 py-2.5"><span className="min-w-0 flex-1 basis-52"><b>{events[d.event] ?? 'Test'}</b><span className="block text-sm text-muted">{dayTime(d.when)}{d.next && `. Next try ${dayTime(d.next)}`}</span></span><Tag tone={d.status === 'sent' ? 'good' : d.status === 'failed' ? 'bad' : 'plain'}>{d.answer ?? 'Waiting'}</Tag>{d.status !== 'sent' && !h.paused && <Button small kind="line" onClick={() => router.post(`/hq/outside/deliveries/${d.id}`, {}, keep)}>Try now</Button>}</li>)}</ul></details>}
                    <div className="mt-3 flex flex-wrap gap-2.5">{!h.paused && <Button small kind="line" onClick={() => router.post(`/hq/outside/hooks/${h.id}/test`, {}, keep)}>Send a test</Button>}<Button small kind="line" onClick={() => router.put(`/hq/outside/hooks/${h.id}`, {}, keep)}>{h.paused ? 'Start again' : 'Pause'}</Button><Button small kind="line" onClick={() => setEnd({ kind: 'hook', id: h.id, name: h.name })}>Remove<span className="sr-only"> {h.name}</span></Button></div></li>)}</ul> : <Empty title="Nobody is listening">Add a system when it wants to know at once that a lead or a payment arrived.</Empty>}</section>
            <Dialog open={add === 'key'} onClose={() => setAdd(null)} title="Make a key"><NewKey rights={rights} /></Dialog>
            <Dialog open={add === 'hook'} onClose={() => setAdd(null)} title="Add a system"><NewHook events={events} /></Dialog>
            <Dialog open={!!secret} onClose={() => setSecret(null)} title={secret?.what === 'key' ? 'Copy this key now' : 'Copy this secret now'}>{secret && <Secret m={secret} done={() => setSecret(null)} />}</Dialog>
            <Dialog open={!!end} onClose={() => setEnd(null)} title={end?.kind === 'key' ? `End the key of ${end.name}?` : `Remove ${end?.name}?`}>{end && <div className="space-y-5"><p>{end.kind === 'key' ? 'That system cannot reach us from this moment. You cannot turn the key on again, but you can make a new one.' : 'It gets no more messages, and its secret is deleted.'}</p><div className="flex gap-3"><Button kind="risk" onClick={() => router.delete(`/hq/outside/${end.kind}s/${end.id}`, { ...keep, onSuccess: () => setEnd(null) })}>{end.kind === 'key' ? 'End it' : 'Remove'}</Button><Button kind="line" onClick={() => setEnd(null)}>Keep it</Button></div></div>}</Dialog>
        </HqLayout>
    );
}

const Choices = ({ title, all, on, set, error }: { title: string; all: Names; on: string[]; set: (v: string[]) => void; error?: string }) => <fieldset><legend className="mb-1 font-semibold">{title}</legend>{Object.entries(all).map(([k, l]) => <Tick key={k} checked={on.includes(k)} onChange={(e) => set(e.target.checked ? [...on, k] : on.filter((x) => x !== k))}>{l}</Tick>)}{error && <p className="mt-1 text-sm font-medium text-red">{error}</p>}</fieldset>;

function NewKey({ rights }: { rights: Names }) {
    const f = useForm({ name: '', rights: [] as string[], days: '365', password: '' });
    return <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); f.post('/hq/outside/keys', { preserveScroll: true, onError: () => f.reset('password') }); }}><Field label="Which system uses it?" maxLength={80} value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} error={f.errors.name} /><Choices title="What may it do?" all={rights} on={f.data.rights} set={(v) => f.setData('rights', v)} error={f.errors.rights} /><Select label="How long does it work?" value={f.data.days} onChange={(e) => f.setData('days', e.target.value)}><option value="30">30 days</option><option value="90">90 days</option><option value="365">One year</option></Select><Field label="Your password" type="password" autoComplete="current-password" value={f.data.password} onChange={(e) => f.setData('password', e.target.value)} error={f.errors.password} /><Button type="submit" busy={f.processing} className="w-full">Make the key</Button></form>;
}

function NewHook({ events }: { events: Names }) {
    const f = useForm({ name: '', url: '', events: [] as string[], password: '' });
    return <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); f.post('/hq/outside/hooks', { preserveScroll: true, onError: () => f.reset('password') }); }}><Field label="Name of the system" maxLength={80} value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} error={f.errors.name} /><Field label="Address" type="url" placeholder="https://" help="The people who run it give you this." value={f.data.url} onChange={(e) => f.setData('url', e.target.value)} error={f.errors.url} /><Choices title="What does it want to hear?" all={events} on={f.data.events} set={(v) => f.setData('events', v)} error={f.errors.events} /><Field label="Your password" type="password" autoComplete="current-password" value={f.data.password} onChange={(e) => f.setData('password', e.target.value)} error={f.errors.password} /><Button type="submit" busy={f.processing} className="w-full">Add it</Button></form>;
}

function Secret({ m, done }: { m: NonNullable<Made>; done: () => void }) {
    const [copied, setCopied] = useState(false);
    return <div className="space-y-5"><p>This is the only time you see it. Send it to the people who run {m.name} in a safe way, and never by ordinary email.</p><p className="rounded-ctl border border-line bg-wash p-4 font-semibold break-all select-all" aria-label="Secret">{m.secret}</p><div className="flex flex-wrap gap-3"><Button onClick={() => navigator.clipboard.writeText(m.secret).then(() => setCopied(true))}>{copied ? <Check size={18} aria-hidden /> : <Copy size={18} aria-hidden />}{copied ? 'Copied' : 'Copy it'}</Button><Button kind="line" onClick={done}>I saved it</Button></div></div>;
}
