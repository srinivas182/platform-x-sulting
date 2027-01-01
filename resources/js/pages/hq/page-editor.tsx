import type { Block } from '@/components/site/types';
import { Area, Button, cx, Dialog, Field, Notice, Select } from '@/components/ui';
import { send } from '@/lib/send';
import { dayTime, useShared } from '@/lib/shared';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowUp, CircleAlert, Copy, Monitor, Plus, Smartphone, Tablet, Trash2 } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { type PageSummary, PageTags } from './website';

type F = { name: string; label: string; type: 'line' | 'text' | 'link' | 'choice'; max: number; required: boolean; options?: Record<string, string> };
type Types = Record<string, { label: string; about: string; fields: F[]; items?: { label: string; max: number } }>;
type Props = { page: PageSummary & { description: string; blocks: Block[]; revision: number; core: boolean }; types: Types; versions: { id: number; when: string; future: boolean; by: string }[] };
type State = 'saved' | 'waiting' | 'saving' | 'problem' | 'conflict';
const widths = { phone: 390, tablet: 820, desktop: 1280 };
const newId = () => Math.random().toString(36).slice(2, 12);

export default function PageEditor({ page, types, versions }: Props) {
    const { brand } = useShared();
    const pageErrors = usePage().props.errors as Record<string, string>;
    const [title, setTitle] = useState(page.title);
    const [description, setDescription] = useState(page.description);
    const [blocks, setBlocks] = useState(page.blocks);
    const [pick, setPick] = useState<string | null>(null);
    const [view, setView] = useState<'edit' | 'see'>('edit');
    const [size, setSize] = useState<keyof typeof widths>('desktop');
    const [state, setState] = useState<State>('saved');
    const [problem, setProblem] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [open, setOpen] = useState<'add' | 'publish' | 'versions' | 'delete' | null>(null);
    const [when, setWhen] = useState<'now' | 'later'>('now');
    const [at, setAt] = useState('');
    const [busy, setBusy] = useState(false);
    const frame = useRef<HTMLIFrameElement>(null);
    const revision = useRef(page.revision);
    const latest = useRef({ title, description, blocks });
    latest.current = { title, description, blocks };
    const dirty = useRef(false);
    const running = useRef<Promise<boolean> | null>(null);
    const all = { ...errors, ...pageErrors };

    const show = useCallback((msg: object) => frame.current?.contentWindow?.postMessage(msg, window.location.origin), []);

    /** Sends one save at a time, and goes again if something changed meanwhile. */
    const save = useCallback(async (): Promise<boolean> => {
        if (running.current) await running.current;
        if (!dirty.current) return true;
        const go = (async () => {
            dirty.current = false;
            setState('saving');
            try {
                const r = await send<{ revision: number }>('PUT', `/hq/website/${page.id}`, { ...latest.current, revision: revision.current });
                if (r.ok) { revision.current = r.data.revision; setErrors({}); setState(dirty.current ? 'waiting' : 'saved'); return true; }
                dirty.current = true;
                setErrors(Object.fromEntries(Object.entries(r.data.errors ?? {}).map(([k, v]) => [k, v[0]])));
                setProblem(r.status === 409 ? (r.data.message ?? '') : r.status === 422 ? 'Fix the marked field to save.' : r.status === 419 || r.status === 401 ? 'You were signed out. Sign in again in another tab, then keep typing here.' : 'Not saved. We will try again.');
                setState(r.status === 409 ? 'conflict' : 'problem');
            } catch {
                dirty.current = true;
                setProblem('You seem to be offline. Keep this page open and we will try again.');
                setState('problem');
            }
            return false;
        })();
        running.current = go;
        const ok = await go;
        running.current = null;
        return ok;
    }, [page.id]);

    const first = useRef(true);
    useEffect(() => {
        show({ blocks });
        if (first.current) { first.current = false; return; }
        dirty.current = true;
        setState((s) => (s === 'conflict' ? s : 'waiting'));
        const t = setTimeout(() => { void save(); }, 900);
        return () => clearTimeout(t);
    }, [title, description, blocks, save, show]);
    useEffect(() => {
        if (state !== 'problem') return;
        const t = setInterval(() => { if (dirty.current) void save(); }, 10000);
        return () => clearInterval(t);
    }, [state, save]);
    useEffect(() => {
        const leave = (e: BeforeUnloadEvent) => { if (dirty.current || running.current) e.preventDefault(); };
        const hear = (e: MessageEvent) => {
            if (e.origin !== window.location.origin || e.source !== frame.current?.contentWindow) return;
            if (e.data?.ready) show({ blocks: latest.current.blocks });
            if (e.data?.pick) { setPick(e.data.pick); setView('edit'); }
        };
        window.addEventListener('beforeunload', leave);
        window.addEventListener('message', hear);
        return () => { window.removeEventListener('beforeunload', leave); window.removeEventListener('message', hear); };
    }, [show]);

    const choose = (id: string | null) => { setPick(id); if (id) show({ show: id }); };
    const change = (id: string, patch: Partial<Block>) => setBlocks((b) => b.map((x) => (x.id === id ? { ...x, ...patch } : x)));
    const move = (n: number, by: number) => setBlocks((b) => { const c = [...b]; const to = n + by; if (to < 0 || to >= c.length) return b; [c[n], c[to]] = [c[to], c[n]]; return c; });
    const add = (type: string) => {
        const t = types[type];
        const b = { id: newId(), type, ...Object.fromEntries(t.fields.map((f) => [f.name, f.options ? Object.keys(f.options)[0] : ''])), ...(t.items ? { items: [{ title: '', text: '' }] } : {}) } as unknown as Block;
        setBlocks((x) => { const c = [...x]; c.splice(pick ? c.findIndex((y) => y.id === pick) + 1 : c.length, 0, b); return c; });
        setOpen(null);
        choose(b.id);
    };
    const act = async (method: 'post' | 'delete', url: string, data: Record<string, string | number> = {}, before = true) => {
        setBusy(true);
        if (before && !(await save())) { setBusy(false); setOpen(null); return; }
        router.visit(url, { method, data: method === 'post' ? { ...data, ...(url.endsWith('publish') ? { revision: revision.current } : {}) } : {}, preserveScroll: true, preserveState: true, onSuccess: () => setOpen(null), onFinish: () => setBusy(false) });
    };
    const leave = async (href: string) => { if (await save()) router.visit(href); };
    const n = blocks.findIndex((b) => b.id === pick);
    const block = blocks[n];
    const status = { saved: 'Saved', waiting: 'Saving soon…', saving: 'Saving…', problem, conflict: problem }[state];
    const publishErrors = Object.entries(pageErrors);

    return (
        <div className="flex h-dvh flex-col bg-wash">
            <Head title={`Edit ${page.name} | ${brand.name} HQ`} />
            <header className="flex items-center gap-x-2 border-b sm:gap-x-4 border-line bg-white px-3 py-2.5 sm:px-5">
                <button type="button" onClick={() => leave('/hq/website')} className="grid size-11 place-items-center rounded-ctl hover:bg-wash" aria-label="Back to all pages"><ArrowLeft size={22} /></button>
                <div className="min-w-0 flex-1"><h1 className="truncate text-xl">{page.name}</h1><p role="status" className={cx('text-sm', state === 'problem' || state === 'conflict' ? 'font-medium text-red' : 'text-muted')}>{status}{state === 'conflict' && <> <button type="button" className="link" onClick={() => { dirty.current = false; window.location.reload(); }}>Reload</button></>}</p></div>
                <div className="hidden xl:block"><PageTags p={{ ...page, changed: page.changed || (page.live && revision.current !== page.revision) }} /></div>
                <Button small kind="line" onClick={() => setOpen('versions')}>Versions</Button>
                {page.canPublish ? <Button small onClick={() => setOpen('publish')}>Publish</Button> : <Button small busy={busy} disabled={!!page.review && state === 'saved'} onClick={() => act('post', `/hq/website/${page.id}/review`)}>{page.review ? 'Waiting for review' : 'Ask for a review'}</Button>}
            </header>
            <div role="group" aria-label="View" className="grid grid-cols-2 border-b border-line bg-white lg:hidden">{(['edit', 'see'] as const).map((v) => <button key={v} type="button" aria-pressed={view === v} onClick={() => setView(v)} className={cx('min-h-12 border-b-[3px] font-semibold', view === v ? 'border-navy text-navy' : 'border-transparent text-muted')}>{v === 'edit' ? 'Edit' : 'See the page'}</button>)}</div>
            <div className="min-h-0 flex-1 lg:grid lg:grid-cols-[400px_1fr]">
                <div className={cx('h-full overflow-y-auto border-r border-line bg-white p-4 sm:p-5', view === 'see' && 'hidden lg:block')}>
                    {block ? (
                        <div key={block.id}>
                            <button type="button" onClick={() => setPick(null)} className="mb-3 flex min-h-11 items-center gap-2 font-semibold text-blue"><ArrowLeft size={18} aria-hidden />All parts of this page</button>
                            <div className="mb-1 flex items-center gap-1"><h2 className="mr-auto text-xl">{types[block.type].label}</h2>
                                {([['Move up', ArrowUp, () => move(n, -1), n === 0], ['Move down', ArrowDown, () => move(n, 1), n === blocks.length - 1], ['Copy', Copy, () => { const c = { ...structuredClone(block), id: newId() }; setBlocks((b) => b.toSpliced(n + 1, 0, c)); choose(c.id); }, blocks.length >= 30], ['Remove', Trash2, () => { setPick(null); setBlocks((b) => b.filter((x) => x.id !== block.id)); }, false]] as const).map(([l, I, fn, off]) => <button key={l} type="button" title={l} aria-label={l} disabled={off} onClick={fn} className="grid size-11 place-items-center rounded-ctl hover:bg-wash disabled:opacity-30"><I size={19} /></button>)}
                            </div>
                            <p className="mb-5 text-sm text-muted">{types[block.type].about}</p>
                            <div className="space-y-5">
                                {types[block.type].fields.map((f) => <One key={f.name} f={f} value={String(block[f.name as keyof Block] ?? '')} error={all[`blocks.${n}.${f.name}`]} set={(v) => change(block.id, { [f.name]: v })} />)}
                                {types[block.type].items && <Items label={types[block.type].items!.label} max={types[block.type].items!.max} items={block.items ?? []} titleOnly={block.type === 'sample'} error={all[`blocks.${n}.items`]} set={(items) => change(block.id, { items })} />}
                            </div>
                        </div>
                    ) : (
                        <>
                            <h2 className="text-lg">Parts of this page</h2>
                            <p className="mb-3 text-sm text-muted">Choose one to change it, or click it in the page.</p>
                            {all.page && <p className="mb-3 rounded-ctl bg-red-wash p-3 font-medium text-red">{all.page}</p>}
                            <ol className="divide-y divide-line border-y border-line">{blocks.map((b, i) => <li key={b.id} className="flex items-center"><button type="button" onClick={() => choose(b.id)} className="min-h-14 min-w-0 flex-1 py-2 pr-2 text-left hover:bg-wash"><span className="block text-sm text-muted">{types[b.type].label}</span><span className="block truncate font-semibold">{b.title || 'No heading yet'}</span></button>{Object.keys(all).some((k) => k.startsWith(`blocks.${i}.`)) && <CircleAlert size={19} className="text-red" aria-label="Needs fixing" />}<button type="button" aria-label={`Move ${b.title || types[b.type].label} up`} disabled={i === 0} onClick={() => move(i, -1)} className="grid size-11 place-items-center disabled:opacity-25"><ArrowUp size={18} /></button><button type="button" aria-label={`Move ${b.title || types[b.type].label} down`} disabled={i === blocks.length - 1} onClick={() => move(i, 1)} className="grid size-11 place-items-center disabled:opacity-25"><ArrowDown size={18} /></button></li>)}</ol>
                            <Button kind="line" className="mt-4 w-full" disabled={blocks.length >= 30} onClick={() => setOpen('add')}><Plus size={18} aria-hidden /> Add a part</Button>
                            <div className="mt-8 space-y-5 border-t border-line pt-6">
                                <h2 className="text-lg">In Google and WhatsApp</h2>
                                <Field label="Title" maxLength={70} value={title} onChange={(e) => setTitle(e.target.value)} error={all.title} />
                                <Area label="Description" rows={3} maxLength={300} help={`${description.length} of about 160 letters`} value={description} onChange={(e) => setDescription(e.target.value)} error={all.description} />
                                <div className="rounded-ctl border border-line p-4" aria-hidden><p className="text-sm text-green">{window.location.host}{page.path}</p><p className="mt-0.5 text-lg leading-snug text-[#1a3fa8]">{title} | {brand.name}</p><p className="mt-1 text-sm text-muted">{description || 'Your description shows here.'}</p></div>
                                {!page.core && <button type="button" className="min-h-11 font-semibold text-red underline underline-offset-3" onClick={() => setOpen('delete')}>Delete this page</button>}
                            </div>
                        </>
                    )}
                </div>
                <div className={cx('flex h-full min-w-0 flex-col', view === 'edit' && 'hidden lg:flex')}>
                    <div role="group" aria-label="Screen size" className="hidden justify-center gap-1 py-2 lg:flex">{([['phone', Smartphone], ['tablet', Tablet], ['desktop', Monitor]] as const).map(([k, I]) => <button key={k} type="button" aria-pressed={size === k} aria-label={`See it on a ${k}`} onClick={() => setSize(k)} className={cx('grid size-11 place-items-center rounded-ctl', size === k ? 'bg-navy text-white' : 'hover:bg-white')}><I size={20} /></button>)}</div>
                    <Frame src={`/hq/website/${page.id}/preview`} name={page.name} width={widths[size]} frame={frame} />
                </div>
            </div>

            <Dialog open={open === 'add'} onClose={() => setOpen(null)} title="Add a part" wide><ul className="grid gap-x-6 sm:grid-cols-2">{Object.entries(types).map(([k, t]) => <li key={k}><button type="button" onClick={() => add(k)} className="h-full w-full border-t border-line px-2 py-3 text-left hover:bg-wash"><b className="font-semibold">{t.label}</b><span className="block text-sm text-muted">{t.about}</span></button></li>)}</ul></Dialog>
            <Dialog open={open === 'publish'} onClose={() => setOpen(null)} title={`Publish ${page.name}`}>
                <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); void act('post', `/hq/website/${page.id}/publish`, when === 'later' ? { at } : {}); }}>
                    {publishErrors.length > 0 && <div role="alert" className="rounded-ctl bg-red-wash p-4 text-red"><p className="font-semibold">Fix this first</p><ul className="mt-1 list-disc pl-5">{publishErrors.map(([k, v]) => <li key={k}>{v}</li>)}</ul></div>}
                    <fieldset><legend className="mb-1 font-semibold">When should visitors see it?</legend>{([['now', 'Now'], ['later', 'At a time I choose']] as const).map(([k, l]) => <label key={k} className="flex min-h-11 items-center gap-3"><input type="radio" name="when" className="size-5 accent-blue" checked={when === k} onChange={() => setWhen(k)} />{l}</label>)}</fieldset>
                    {when === 'later' && <Field type="datetime-local" label="Date and time" help="South African time" required value={at} onChange={(e) => setAt(e.target.value)} error={pageErrors.at} />}
                    {page.live && <p className="text-muted">The version that is live now is kept. You can bring it back at any time.</p>}
                    <Button type="submit" busy={busy} className="w-full">{when === 'now' ? 'Publish now' : 'Schedule it'}</Button>
                </form>
            </Dialog>
            <Dialog open={open === 'versions'} onClose={() => setOpen(null)} title="Versions">{versions.length ? <ul className="divide-y divide-line">{versions.map((v, i) => { const current = !v.future && versions.slice(0, i).every((x) => x.future); return <li key={v.id} className="flex flex-wrap items-center justify-between gap-3 py-3"><span><b>{v.future ? 'Goes live' : current ? 'Live since' : 'Was live from'} {dayTime(v.when)}</b><span className="block text-sm text-muted">Published by {v.by}</span></span>{v.future ? page.canPublish && <Button small kind="line" busy={busy} onClick={() => act('delete', `/hq/website/${page.id}/schedule`, {}, false)}>Cancel</Button> : <Button small kind="line" busy={busy} onClick={async () => { if (await save()) router.post(`/hq/website/${page.id}/restore/${v.id}`, {}, { preserveState: false }); }}>Bring back</Button>}</li>; })}</ul> : <p>Nothing is published yet. Every version you publish will be kept here.</p>}{versions.length > 0 && <p className="mt-4 text-sm text-muted">Bringing one back replaces your draft. Visitors see it after you publish.</p>}</Dialog>
            <Dialog open={open === 'delete'} onClose={() => setOpen(null)} title={`Delete ${page.name}?`}><p>Visitors will no longer find it, and its versions are deleted too. This cannot be undone.</p>{page.canPublish ? <div className="mt-5 flex gap-3"><Button kind="risk" busy={busy} onClick={() => { dirty.current = false; void act('delete', `/hq/website/${page.id}`, {}, false); }}>Delete the page</Button><Button kind="line" onClick={() => setOpen(null)}>Keep it</Button></div> : <p className="mt-4 font-medium">Only an administrator can delete a page.</p>}</Dialog>
            <p className="sr-only"><Link href="/hq">Today</Link></p>
            <Notice />
        </div>
    );
}

/** Shows the page at its true width, made smaller to fit. */
function Frame({ src, name, width, frame }: { src: string; name: string; width: number; frame: React.RefObject<HTMLIFrameElement | null> }) {
    const box = useRef<HTMLDivElement>(null);
    const [s, setS] = useState({ w: 0, h: 0 });
    useEffect(() => {
        if (!box.current) return;
        const o = new ResizeObserver(([e]) => setS({ w: e.contentRect.width, h: e.contentRect.height }));
        o.observe(box.current);
        return () => o.disconnect();
    }, []);
    const small = s.w < 600;
    const real = small ? 390 : width;
    const scale = s.w ? Math.min(1, s.w / real) : 1;
    return <div ref={box} className="min-h-0 flex-1 overflow-hidden lg:mx-5 lg:mb-5"><iframe ref={frame} title={`How ${name} looks`} src={src} className="mx-auto block border border-line bg-white" style={{ width: real, height: s.h / scale, transform: `scale(${scale})`, transformOrigin: 'top left', marginLeft: Math.max(0, (s.w - real * scale) / 2) }} /></div>;
}

function One({ f, value, set, error }: { f: F; value: string; set: (v: string) => void; error?: string }) {
    const p = { label: f.label, optional: !f.required && f.type !== 'choice', value, error };
    if (f.type === 'choice') return <Select {...p} onChange={(e) => set(e.target.value)}>{Object.entries(f.options ?? {}).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>;
    if (f.type === 'text') return <Area {...p} rows={f.max > 1000 ? 14 : 4} maxLength={f.max} onChange={(e) => set(e.target.value)} />;
    return <Field {...p} maxLength={f.max} placeholder={f.type === 'link' ? '/contact' : undefined} onChange={(e) => set(e.target.value)} />;
}

function Items({ label, max, items, set, titleOnly, error }: { label: string; max: number; items: { title: string; text: string }[]; set: (i: { title: string; text: string }[]) => void; titleOnly: boolean; error?: string }) {
    const edit = (n: number, patch: object) => set(items.map((x, i) => (i === n ? { ...x, ...patch } : x)));
    return (
        <div>
            {error && <p className="mb-3 font-medium text-red">{error}</p>}
            <ol className="space-y-5">{items.map((x, n) => <li key={n} className="border-t border-line pt-4"><div className="flex items-end gap-1"><div className="flex-1"><Field label={`${label} ${n + 1}`} maxLength={160} value={x.title} onChange={(e) => edit(n, { title: e.target.value })} /></div><button type="button" aria-label={`Move ${label.toLowerCase()} ${n + 1} up`} disabled={n === 0} onClick={() => { const c = [...items]; [c[n - 1], c[n]] = [c[n], c[n - 1]]; set(c); }} className="grid h-12 w-10 place-items-center disabled:opacity-25"><ArrowUp size={18} /></button><button type="button" aria-label={`Remove ${label.toLowerCase()} ${n + 1}`} onClick={() => set(items.filter((_, i) => i !== n))} className="grid h-12 w-10 place-items-center"><Trash2 size={18} /></button></div>{!titleOnly && <div className="mt-3"><Area label={label === 'Question' ? 'Answer' : 'Text'} rows={3} maxLength={800} value={x.text} onChange={(e) => edit(n, { text: e.target.value })} /></div>}</li>)}</ol>
            <Button small kind="line" className="mt-4" disabled={items.length >= max} onClick={() => set([...items, { title: '', text: '' }])}><Plus size={17} aria-hidden /> Add a {label.toLowerCase()}</Button>
        </div>
    );
}
