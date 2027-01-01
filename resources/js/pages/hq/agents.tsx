import { Area, Brackets, Button, cx, Dialog, Empty, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, rand, useShared } from '@/lib/shared';
import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

export const agentTone = { applied: 'warn', training: 'info', active: 'good', suspended: 'bad', declined: 'plain' } as const;
type C = { id: number; agent: string; details: { name: string; company: string; note: string }; known: string | null; lead: { id: number; stage: string; open: boolean; owner: string | null; agent: string | null; since: string } | null; when: string };
type Props = { agents: { id: number; name: string; area: string | null; status: keyof typeof agentTone; open: number; won: number; earned: number; when: string }[]; claims: C[]; statuses: Record<string, string> };

export default function Agents({ agents, claims, statuses }: Props) {
    const { me } = useShared();
    const can = !!me?.can.includes('agents.manage');
    const [act, setAct] = useState<C | null>(null);
    return (
        <HqLayout title="Agents" lead="People who sell for us. They see their own leads and nothing else.">
            {claims.length > 0 && <div className="mb-8"><Brackets><section className="bg-white p-5 sm:p-6"><h2 className="text-xl">Who keeps this company?</h2><p className="text-muted">An agent brought someone we may already know.</p><ul className="mt-2 divide-y divide-line">{claims.map((c, n) => <li key={c.id} className="flex flex-wrap items-center justify-between gap-4 py-4"><div className="min-w-0 flex-1 basis-72"><p><b>{c.details.company}</b>, brought by {c.agent} on {day(c.when)}</p><p>{c.lead ? <>We have <Link className="link" href={`/hq/leads/${c.lead.id}`}>a lead</Link> since {day(c.lead.since)}: {c.lead.stage.toLowerCase()}{c.lead.agent ? `, with the agent ${c.lead.agent}` : c.lead.owner ? `, with ${c.lead.owner}` : ', with nobody'}.</> : `We know ${c.known}, but there is no lead.`}</p><p className="text-sm text-muted">“{c.details.note}”</p></div>{can && <Button small kind={n === 0 ? 'main' : 'line'} onClick={() => setAct(c)}>Decide<span className="sr-only"> about {c.details.company}</span></Button>}</li>)}</ul></section></Brackets></div>}
            {agents.length ? <ul className="panel divide-y divide-line">{agents.map((a) => <li key={a.id}><Link href={`/hq/agents/${a.id}`} className="flex flex-wrap items-center gap-x-6 gap-y-2 px-5 py-4 hover:bg-wash sm:px-6"><div className="min-w-0 flex-1 basis-52"><b>{a.name}</b><span className="block text-sm text-muted">{a.area}</span></div><span className="text-sm sm:basis-72">{['active', 'suspended'].includes(a.status) ? `${a.open} open, ${a.won} won, ${rand(a.earned)} earned` : `Applied ${day(a.when)}`}</span><span className="sm:w-24 sm:text-right"><Tag tone={agentTone[a.status]}>{statuses[a.status]}</Tag></span></Link></li>)}</ul> : <Empty title="No agents yet">People apply at /agents/apply. Share that address with someone you trust.</Empty>}
            <Dialog open={!!act} onClose={() => setAct(null)} title={`Who keeps ${act?.details.company}?`}>{act && <Decide c={act} done={() => setAct(null)} />}</Dialog>
        </HqLayout>
    );
}

function Decide({ c, done }: { c: C; done: () => void }) {
    const f = useForm<{ pick: '' | 'no' | 'found' | 'given'; note: string }>({ pick: '', note: '' });
    const e = f.errors as Record<string, string>;
    const o = ([['no', 'Our team', 'The agent stops here and sees your reason.'], ['found', c.agent, 'They found this client. They earn the full agent rate.'], ['given', `${c.agent}, to close it`, 'We found this client. They earn the closing rate.']] as const);
    return <form className="space-y-5" onSubmit={(x) => { x.preventDefault(); f.transform((d) => ({ yes: d.pick !== 'no', how: d.pick === 'no' ? null : d.pick, note: d.note })); f.put(`/hq/agent-claims/${c.id}`, { preserveScroll: true, onSuccess: done }); }}><fieldset className="space-y-2"><legend className="sr-only">Who keeps it</legend>{o.map(([k, l, t]) => <label key={k} className={cx('flex cursor-pointer gap-3 rounded-ctl border-[1.5px] p-4 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-blue', f.data.pick === k ? 'border-navy bg-blue-wash' : 'border-field')}><input type="radio" name="pick" className="mt-1 size-5 shrink-0 accent-blue" checked={f.data.pick === k} onChange={() => f.setData('pick', k)} /><span><b>{l}</b><span className="block text-sm text-muted">{t}</span></span></label>)}</fieldset><Area label="Why?" help="The agent sees this." rows={2} maxLength={300} value={f.data.note} onChange={(x) => f.setData('note', x.target.value)} error={e.note} /><Button type="submit" busy={f.processing} disabled={!f.data.pick} className="w-full">Save my decision</Button></form>;
}
