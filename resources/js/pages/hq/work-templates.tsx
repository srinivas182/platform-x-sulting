import { Button, Dialog } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

type I = { stage: string; kind: string; title: string; client: boolean };
type T = { id: number; name: string; items: I[] };

export default function WorkTemplates({ templates, stages }: { templates: T[]; stages: Record<string, string> }) {
    const [open, setOpen] = useState<number | null>(null);
    const t = templates.find((x) => x.id === open);
    return (
        <HqLayout title="Work plans" lead={<><Link href="/hq/engagements" className="link">Client work</Link>. New work starts with the plan for its service.</>}>
            <ul className="panel divide-y divide-line">{templates.map((x) => <li key={x.id} className="flex flex-wrap items-center gap-x-6 gap-y-3 px-5 py-4 sm:px-6"><div className="min-w-0 flex-1 basis-60"><h2 className="text-lg">{x.name}</h2><p className="text-sm text-muted">{x.items.length} steps, {x.items.filter((i) => i.kind === 'approval').length} client approvals</p></div><Button small kind="line" onClick={() => setOpen(x.id)}>Change<span className="sr-only"> {x.name}</span></Button></li>)}</ul>
            <Dialog open={!!t} onClose={() => setOpen(null)} title={t?.name ?? ''} wide>{t && <Edit key={t.id} t={t} stages={stages} done={() => setOpen(null)} />}</Dialog>
        </HqLayout>
    );
}

function Edit({ t, stages, done }: { t: T; stages: Record<string, string>; done: () => void }) {
    const f = useForm({ items: t.items });
    const errors = Object.values(f.errors as Record<string, string>);
    const put = (n: number, x: Partial<I>) => f.setData('items', f.data.items.map((i, k) => (k === n ? { ...i, ...x } : i)));
    return <form className="space-y-7" onSubmit={(e) => { e.preventDefault(); f.transform((d) => ({ items: Object.keys(stages).flatMap((s) => d.items.filter((i) => i.stage === s)) })); f.put(`/hq/work-plans/${t.id}`, { preserveScroll: true, onSuccess: done }); }}>{Object.entries(stages).map(([s, l]) => <fieldset key={s}><legend className="font-display text-lg font-semibold text-navy">{l}</legend><div className="mt-2 space-y-3">{f.data.items.map((i, n) => i.stage === s && <div key={n} className="grid grid-cols-[1fr_44px] gap-2 sm:grid-cols-[150px_1fr_120px_44px] sm:items-center"><select aria-label="Kind" className="field order-2 sm:order-none" value={i.kind} onChange={(e) => put(n, { kind: e.target.value })}><option value="task">Task</option><option value="milestone">Milestone</option><option value="approval">Client approval</option></select><textarea rows={1} aria-label="Step" maxLength={200} className="field field-sizing-content min-h-0 resize-none" value={i.title} onChange={(e) => put(n, { title: e.target.value.replace(/\n/g, ' ') })} /><label className="order-3 flex min-h-11 items-center gap-2 text-sm sm:order-none"><input type="checkbox" className="size-5 accent-blue" checked={i.client || i.kind === 'approval'} disabled={i.kind === 'approval'} onChange={(e) => put(n, { client: e.target.checked })} />Client sees</label><button type="button" aria-label={`Remove ${i.title || 'this step'}`} onClick={() => f.setData('items', f.data.items.filter((_, k) => k !== n))} className="order-1 grid size-11 place-items-center sm:order-none"><Trash2 size={18} /></button></div>)}</div><Button small kind="line" className="mt-3" onClick={() => f.setData('items', [...f.data.items, { stage: s, kind: 'task', title: '', client: false }])}><Plus size={17} aria-hidden />Add a step</Button></fieldset>)}{errors[0] && <p role="alert" className="font-medium text-red">{errors[0]}</p>}<Button type="submit" busy={f.processing} className="w-full">Save the plan</Button></form>;
}
