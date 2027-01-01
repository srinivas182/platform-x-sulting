import { ListEditor } from '@/components/lines-editor';
import { Area, Button, Dialog, Field, Tag, Tick } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day } from '@/lib/shared';
import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

type T = { id: number; name: string; content: { summary: string; scope: string[]; exclusions: string[]; assumptions: string[] }; terms: string; checkedBy: string | null; checkedAt: string | null };

export default function Templates({ templates }: { templates: T[] }) {
    const [open, setOpen] = useState<number | null>(null);
    const t = templates.find((x) => x.id === open);
    const waiting = templates.filter((x) => !x.checkedAt).length;
    return (
        <HqLayout title="Templates and terms" lead={<><Link href="/hq/proposals" className="link">Proposals</Link>. Each new proposal starts from one of these.</>}>
            {waiting > 0 && <p className="mb-5 rounded-ctl bg-gold-wash p-4 text-gold-deep">The terms are our draft. Ask a South African lawyer to check them, then record their name here. Until then, every proposal needs approval.</p>}
            <ul className="panel divide-y divide-line">{templates.map((x) => <li key={x.id} className="flex flex-wrap items-center gap-x-6 gap-y-3 px-5 py-4 sm:px-6"><div className="min-w-0 flex-1 basis-60"><h2 className="text-lg">{x.name}</h2><p className="text-sm text-muted">{x.content.scope.length} things included</p></div>{x.checkedAt ? <Tag tone="good">Terms checked by {x.checkedBy}, {day(x.checkedAt)}</Tag> : <Tag tone="warn">Terms not checked</Tag>}<Button small kind="line" onClick={() => setOpen(x.id)}>Change<span className="sr-only"> {x.name}</span></Button></li>)}</ul>
            <Dialog open={!!t} onClose={() => setOpen(null)} title={t?.name ?? ''} wide>{t && <Edit key={t.id} t={t} done={() => setOpen(null)} />}</Dialog>
        </HqLayout>
    );
}

function Edit({ t, done }: { t: T; done: () => void }) {
    const f = useForm({ content: { summary: t.content.summary, scope: t.content.scope, exclusions: t.content.exclusions, assumptions: t.content.assumptions }, terms: t.terms, checked_by: t.checkedBy ?? '', all: false });
    const e = f.errors as Record<string, string>;
    const set = (x: Partial<typeof f.data.content>) => f.setData('content', { ...f.data.content, ...x });
    return <form className="space-y-6" onSubmit={(x) => { x.preventDefault(); f.put(`/hq/proposal-templates/${t.id}`, { preserveScroll: true, onSuccess: done }); }}><Area label="In short" rows={3} value={f.data.content.summary} onChange={(x) => set({ summary: x.target.value })} error={e['content.summary']} /><ListEditor label="What they get" items={f.data.content.scope} set={(scope) => set({ scope })} error={e['content.scope']} /><ListEditor label="What is not included" items={f.data.content.exclusions} set={(exclusions) => set({ exclusions })} /><ListEditor label="What we are assuming" items={f.data.content.assumptions} set={(assumptions) => set({ assumptions })} /><Area label="Terms" rows={12} value={f.data.terms} onChange={(x) => f.setData('terms', x.target.value)} error={e.terms} /><Field label="Which lawyer checked these terms?" optional help="Clear this if you change the words, until they are checked again." value={f.data.checked_by} onChange={(x) => f.setData('checked_by', x.target.value)} error={e.checked_by} /><Tick checked={f.data.all} onChange={(x) => f.setData('all', x.target.checked)}>Use these terms, and this lawyer’s name, for every template</Tick><Button type="submit" busy={f.processing} className="w-full">Save</Button></form>;
}
