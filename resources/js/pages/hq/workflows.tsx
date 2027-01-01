import { Area, Brackets, Button, Empty, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, useShared } from '@/lib/shared';
import { Link, router, useForm } from '@inertiajs/react';

export const flowTone = { draft: 'plain', review: 'warn', on: 'good', off: 'plain' } as const;
type W = { id: number; name: string; status: keyof typeof flowTone; when: string; steps: number; runs: number; live: number; bad: number };
type Props = { workflows: W[]; asking: { id: number; workflow: string; leadId: number; lead: string; text: string; when: string }[]; ready: { id: string; name: string; line: string }[]; statuses: Record<string, string>; claude: boolean };

export default function Workflows({ workflows, asking, ready, statuses, claude }: Props) {
    const { me } = useShared();
    const edit = !!me?.can.includes('workflows.edit');
    const decide = !!me?.can.includes('workflows.approve');
    const f = useForm({ text: '' });
    const answer = (id: number, yes: boolean) => router.post(`/hq/workflow-runs/${id}/decide`, { yes }, { preserveScroll: true });
    return (
        <HqLayout title="Workflows" lead="When something happens, the next step follows by itself. Everything stops when the person replies.">
            {asking.length > 0 ? <div className="mb-8"><Brackets><section className="bg-white p-5 sm:p-6"><h2 className="text-xl">Your decision</h2><ul className="mt-2 divide-y divide-line">{asking.map((a, n) => <li key={a.id} className="flex flex-wrap items-center justify-between gap-4 py-4"><div className="min-w-0 flex-1 basis-64"><p><b>{a.text}</b></p><p className="text-sm text-muted"><Link className="link" href={`/hq/leads/${a.leadId}`}>{a.lead}</Link>, {a.workflow}, since {day(a.when)}</p></div>{decide && <div className="flex gap-2"><Button small kind={n === 0 ? 'main' : 'line'} onClick={() => answer(a.id, true)}>Yes, go on<span className="sr-only"> with {a.lead}</span></Button><Button small kind="line" onClick={() => answer(a.id, false)}>No, stop<span className="sr-only"> for {a.lead}</span></Button></div>}</li>)}</ul></section></Brackets></div>
                : edit && <div className="mb-8"><Brackets><form className="bg-white p-5 sm:p-6" onSubmit={(e) => { e.preventDefault(); f.post('/hq/workflows'); }}><h2 className="text-xl">Say what should happen</h2><p className="mt-1 mb-4 text-muted">{claude ? 'Claude writes a draft from your words. You read and test it first. Do not type client names here.' : 'We find the closest ready workflow. Connect Claude under Integrations to get your own draft.'}</p><Area label="In your own words" rows={2} maxLength={1000} placeholder="When someone misses a call, wait two days, then ask the owner to phone them" value={f.data.text} onChange={(e) => f.setData('text', e.target.value)} error={f.errors.text} /><Button type="submit" className="mt-4" busy={f.processing} disabled={f.data.text.trim().length < 10}>Make a draft</Button></form></Brackets></div>}
            {workflows.length ? <ul className="panel divide-y divide-line">{workflows.map((w) => <li key={w.id}><Link href={`/hq/workflows/${w.id}`} className="flex flex-wrap items-center gap-x-6 gap-y-2 px-5 py-4 hover:bg-wash sm:px-6"><div className="min-w-0 flex-1 basis-60"><b>{w.name}</b><span className="block text-sm text-muted">{w.when}, {w.steps === 1 ? 'one step' : `${w.steps} steps`}</span></div><p className="text-sm sm:basis-60">{w.runs > 0 && `${w.runs === 1 ? 'Ran once' : `Ran ${w.runs} times`}${w.live ? `, ${w.live} inside now` : ''}`}{w.bad > 0 && <span className="block font-medium text-red">{w.bad} need help</span>}</p><span className="sm:w-40 sm:text-right"><Tag tone={flowTone[w.status]}>{statuses[w.status]}</Tag></span></Link></li>)}</ul> : <Empty title="No workflows yet">Start from a ready one below. It stays a draft until someone tests it and an administrator switches it on.</Empty>}
            {edit && <section className="mt-9"><div className="mb-4 flex flex-wrap items-center justify-between gap-3"><h2 className="text-xl">Ready to start from</h2><Button small kind="line" onClick={() => router.post('/hq/workflows')}>Start empty</Button></div><ul className="grid border-t border-line md:grid-cols-2 md:gap-x-10">{ready.map((r) => <li key={r.id} className="flex items-center justify-between gap-4 border-b border-line py-4"><div><b>{r.name}</b><p className="text-sm text-muted">{r.line}</p></div><Button small kind="line" onClick={() => router.post('/hq/workflows', { ready: r.id })}>Use<span className="sr-only"> {r.name}</span></Button></li>)}</ul></section>}
        </HqLayout>
    );
}
