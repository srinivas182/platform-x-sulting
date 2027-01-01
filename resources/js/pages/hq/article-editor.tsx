import { Area, Button, Field, Select, Tick } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { useShared } from '@/lib/shared';
import { Link, router, useForm } from '@inertiajs/react';
import { Check, Circle, Trash2 } from 'lucide-react';
import { useEffect } from 'react';

type A = { id: number; kind: string; title: string; summary: string; body: string; author_name: string | null; author_role: string | null; sources: { title: string; url: string }[]; sector_id: number | null; service_id: number | null; client_approved: boolean; live: boolean; href: string; missing: string[]; reviewer: string | null };
type Opt = { id: number; name: string };

export default function ArticleEditor({ article: a, kinds, sectors, services }: { article: A; kinds: Record<string, string>; sectors: Opt[]; services: Opt[] }) {
    const { me } = useShared();
    const publish = me?.can.includes('content.publish');
    const f = useForm({ kind: a.kind, title: a.title, summary: a.summary, body: a.body, author_name: a.author_name ?? '', author_role: a.author_role ?? '', sources: a.sources, sector_id: a.sector_id ?? ('' as number | ''), service_id: a.service_id ?? ('' as number | ''), client_approved: a.client_approved });
    const e = f.errors as Record<string, string>;
    const client = ['case_study', 'project'].includes(f.data.kind);
    useEffect(() => {
        const leave = (x: BeforeUnloadEvent) => { if (f.isDirty) x.preventDefault(); };
        window.addEventListener('beforeunload', leave);
        return () => window.removeEventListener('beforeunload', leave);
    }, [f.isDirty]);
    const source = (n: number, patch: object) => f.setData('sources', f.data.sources.map((s, i) => (i === n ? { ...s, ...patch } : s)));
    return (
        <HqLayout title={a.title} lead={<><Link href="/hq/library" className="link">Library</Link>. {a.live ? `Live. Checked by ${a.reviewer}.` : 'Draft. Visitors cannot see it.'}</>}>
            <form className="grid items-start gap-6 xl:grid-cols-[1fr_350px]" onSubmit={(x) => { x.preventDefault(); f.put(`/hq/library/${a.id}`, { preserveScroll: true, onSuccess: () => f.setDefaults() }); }}>
                <div className="panel space-y-5 p-5 sm:p-7">
                    <Field label="Title" required maxLength={120} value={f.data.title} onChange={(x) => f.setData('title', x.target.value)} error={e.title} />
                    <Area label="Summary" help="One or two sentences. This shows in lists and when someone shares the link." rows={2} maxLength={400} value={f.data.summary} onChange={(x) => f.setData('summary', x.target.value)} error={e.summary} />
                    <Area label="Text" help="Start a line with ## for a heading or - for a list. Put ** around words to make them bold." rows={20} value={f.data.body} onChange={(x) => f.setData('body', x.target.value)} error={e.body} />
                    <fieldset><legend className="font-semibold">Sources</legend><p className="text-sm text-muted">{client ? 'Optional for client stories.' : 'Name where every fact and number comes from.'}</p>
                        {f.data.sources.map((s, n) => <div key={n} className="mt-4 flex flex-wrap items-start gap-3 border-t border-line pt-4"><div className="flex-1 basis-52"><Field label={`Source ${n + 1}`} value={s.title} onChange={(x) => source(n, { title: x.target.value })} error={e[`sources.${n}.title`]} /></div><div className="flex-1 basis-52"><Field label="Link" type="url" placeholder="https://" value={s.url} onChange={(x) => source(n, { url: x.target.value })} error={e[`sources.${n}.url`]} /></div><button type="button" aria-label={`Remove source ${n + 1}`} onClick={() => f.setData('sources', f.data.sources.filter((_, i) => i !== n))} className="mt-7 grid size-12 place-items-center"><Trash2 size={19} /></button></div>)}
                        <Button small kind="line" className="mt-4" onClick={() => f.setData('sources', [...f.data.sources, { title: '', url: '' }])}>Add a source</Button>
                    </fieldset>
                </div>
                <div className="space-y-6 xl:sticky xl:top-6">
                    <section className="panel p-5 sm:p-6">
                        <h2 className="text-lg">{a.live ? 'Live in Insights' : 'Before it goes live'}</h2>
                        <ul className="mt-3 space-y-2">{a.missing.map((m) => <li key={m} className="flex gap-2.5"><Circle size={18} className="mt-1 shrink-0 text-muted" aria-hidden />{m}</li>)}{!a.missing.length && <li className="flex gap-2.5"><Check size={20} className="mt-0.5 shrink-0 text-green" aria-hidden />Everything needed is here</li>}</ul>
                        <div className="mt-5 grid gap-3">
                            {f.isDirty || !publish || a.live || a.missing.length ? <Button type="submit" busy={f.processing} disabled={!f.isDirty}>{f.isDirty ? 'Save' : 'Saved'}</Button> : <Button busy={f.processing} onClick={() => router.post(`/hq/library/${a.id}/publish`, {}, { preserveScroll: true })}>I have checked it. Publish</Button>}
                            <a className="btn btn-line" href={a.href} target="_blank" rel="noopener">{a.live ? 'View it' : 'See how it looks'}</a>
                            {a.live && publish && <Button kind="line" onClick={() => router.post(`/hq/library/${a.id}/unpublish`, {}, { preserveScroll: true })}>Take it back to draft</Button>}
                        </div>
                        {e.publish && <p role="alert" className="mt-3 font-medium text-red">{e.publish}</p>}
                    </section>
                    <section className="panel space-y-5 p-5 sm:p-6">
                        <Select label="What is it?" value={f.data.kind} onChange={(x) => f.setData('kind', x.target.value)}>{Object.entries(kinds).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>
                        <Field label="Author" help="A real person who stands behind it." value={f.data.author_name} onChange={(x) => f.setData('author_name', x.target.value)} error={e.author_name} />
                        <Field label="Their role" optional value={f.data.author_role} onChange={(x) => f.setData('author_role', x.target.value)} error={e.author_role} />
                        <Select label="Sector" optional value={f.data.sector_id} onChange={(x) => f.setData('sector_id', x.target.value ? Number(x.target.value) : '')}><option value="">All sectors</option>{sectors.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select>
                        <Select label="Service to show at the end" optional value={f.data.service_id} onChange={(x) => f.setData('service_id', x.target.value ? Number(x.target.value) : '')}><option value="">None</option>{services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select>
                        {client && <Tick checked={f.data.client_approved} onChange={(x) => f.setData('client_approved', x.target.checked)}>The client approved this story in writing</Tick>}
                    </section>
                </div>
            </form>
        </HqLayout>
    );
}
