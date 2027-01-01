import { ButtonLink, Dialog, Empty, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { useShared } from '@/lib/shared';
import { useState } from 'react';

type C = { id: number; name: string; service: string; questions: number; problems: number; version: number | null; changed: boolean; live: boolean; href: string; started: number; finished: number; reports: number; steps: { text: string; reached: number; some: boolean }[] };
const share = (a: number, b: number) => (b ? `${Math.min(100, Math.round((a / b) * 100))}%` : '');

export default function Checks({ checks }: { checks: C[] }) {
    const { me } = useShared();
    const edit = me?.can.includes('checks.edit');
    const [open, setOpen] = useState<number | null>(null);
    const c = checks.find((x) => x.id === open);
    return (
        <HqLayout title="Free checks" lead="Each check scores price, risk, value, cost and scale. Visitors use only the version a specialist approved.">
            {checks.length ? <ul className="panel divide-y divide-line">{checks.map((x) => (
                <li key={x.id} className="grid items-center gap-x-8 gap-y-4 px-5 py-5 sm:px-6 lg:grid-cols-[1fr_330px_auto]">
                    <div><div className="flex flex-wrap items-center gap-2.5"><h2 className="text-lg">{x.name}</h2>{x.live ? <Tag tone="good">Live</Tag> : x.version ? <Tag tone="info">Approved, service not live</Tag> : <Tag tone="warn">Scoring not approved</Tag>}{x.changed && <Tag tone="warn">Changes not approved</Tag>}</div><p className="text-sm text-muted">{x.service}. {x.questions} questions{x.problems > 0 && `, ${x.problems} to fix`}</p></div>
                    <dl className="grid grid-cols-3 text-sm">{([['Started', x.started, ''], ['Finished', x.finished, share(x.finished, x.started)], ['Asked for report', x.reports, share(x.reports, x.finished)]] as const).map(([l, n, s]) => <div key={l}><dt className="text-muted">{l}</dt><dd><b className="font-display text-lg font-semibold text-navy">{n}</b> {s && <span className="text-muted">{s}</span>}</dd></div>)}</dl>
                    <span className="flex gap-2"><button type="button" className="btn btn-line btn-sm" onClick={() => setOpen(x.id)}>Where people stop<span className="sr-only"> in {x.name}</span></button>{edit && <ButtonLink small kind="line" href={`/hq/checks/${x.id}`}>Edit<span className="sr-only"> {x.name}</span></ButtonLink>}</span>
                </li>
            ))}</ul> : <Empty title="No checks yet">Run the starting content, or ask your developer to load it.</Empty>}
            <Dialog open={!!c} onClose={() => setOpen(null)} title={c ? `Where people stop in ${c.name}` : ''} wide>{c && (c.started ? <ol className="space-y-3">{c.steps.map((s, n) => <li key={n}><div className="flex justify-between gap-4"><span>{s.text}{s.some && <span className="text-muted"> (not shown to everyone)</span>}</span><b>{s.reached}</b></div><div className="mt-1 h-2.5 rounded-full bg-[#e6ebf3]" aria-hidden><div className="h-full rounded-full bg-b-blue" style={{ width: `${Math.min(100, (s.reached / c.started) * 100)}%` }} /></div></li>)}</ol> : <p>Nobody has started it yet. This will show how many people reach each question.</p>)}</Dialog>
        </HqLayout>
    );
}
