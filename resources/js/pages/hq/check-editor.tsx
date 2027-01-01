import { type Answers, type Q, type Result } from '@/components/checks/logic';
import { Findings, ScoreCard } from '@/components/checks/result-view';
import { Runner } from '@/components/checks/runner';
import { Area, Button, cx, Dialog, Field, Select, Tick } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { send } from '@/lib/send';
import { day, useShared } from '@/lib/shared';
import { Link, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, CircleAlert, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';

type FullQ = Omit<Q, 'options'> & { area: string; options: { id: string; label: string; points: number }[]; bands: { from: number; points: number }[] };
type Def = { intro: string; questions: FullQ[]; areas: Record<string, { weight: number; gap: string; action: string }>; bands: { from: number; label: string; text: string }[]; value: { kind: string; base: string; spent: string; done: string; low: number; high: number; times: number; title: string; text: string; assumptions: string[] } };
type Props = { check: { id: number; name: string; service: string; definition: Def; revision: number; problems: string[]; version: { number: number; by: string; role: string; when: string; same: boolean } | null }; areas: Record<string, string>; sectors: { slug: string; name: string }[] };
const newId = () => 'q' + Math.random().toString(36).slice(2, 9);
const kinds = { choice: 'Choose one answer', slider: 'Slider', number: 'Number', money: 'Rand amount' };
const tabs = { questions: 'Questions', scoring: 'Scoring and advice', value: 'Rand estimate' };

export default function CheckEditor({ check: c, areas, sectors }: Props) {
    const { me } = useShared();
    const f = useForm({ name: c.name, definition: c.definition });
    const d = f.data.definition;
    const set = (patch: Partial<Def>) => f.setData('definition', { ...d, ...patch });
    const [tab, setTab] = useState<keyof typeof tabs>('questions');
    const [open, setOpen] = useState<string | null>(null);
    const [approving, setApproving] = useState(false);
    const [trying, setTrying] = useState(false);
    const errors = f.errors as Record<string, string>;
    useEffect(() => { const leave = (e: BeforeUnloadEvent) => { if (f.isDirty) e.preventDefault(); }; window.addEventListener('beforeunload', leave); return () => window.removeEventListener('beforeunload', leave); }, [f.isDirty]);
    const save = () => { f.transform((x) => ({ ...x, revision: c.revision })); f.put(`/hq/checks/${c.id}`, { preserveScroll: true, onSuccess: () => f.setDefaults() }); };
    const edit = (id: string, patch: Partial<FullQ>) => set({ questions: d.questions.map((q) => (q.id === id ? { ...q, ...patch } : q)) });
    const swap = (n: number, m: number) => { const q = [...d.questions]; [q[n], q[m]] = [q[m], q[n]]; set({ questions: q }); };
    const total = Object.values(d.areas).reduce((a, x) => a + Number(x.weight), 0);
    const ready = !f.isDirty && !c.problems.length && !c.version?.same;
    return (
        <HqLayout title={c.name} lead={<><Link href="/hq/checks" className="link">Free checks</Link>. For {c.service}. {c.version ? `Visitors use version ${c.version.number}, approved by ${c.version.by} (${c.version.role}) on ${day(c.version.when)}.` : 'No version is approved yet, so visitors cannot use it.'}</>}
            action={<div className="flex flex-wrap gap-3"><Button kind="line" onClick={() => setTrying(true)}>Try it</Button>{ready && me?.can.includes('checks.approve') ? <Button onClick={() => setApproving(true)}>Approve the scoring</Button> : <Button busy={f.processing} disabled={!f.isDirty} onClick={save}>{f.isDirty ? 'Save' : 'Saved'}</Button>}</div>}>
            {errors.name && <p role="alert" className="mb-5 rounded-ctl bg-red-wash p-4 font-medium text-red">{errors.name}</p>}
            {c.problems.length > 0 && !f.isDirty && <div className="mb-5 flex gap-3 rounded-ctl bg-gold-wash p-4 text-gold-deep"><CircleAlert size={20} className="mt-0.5 shrink-0" aria-hidden /><div><b>Before this can be approved</b><ul className="list-disc pl-5">{c.problems.map((p) => <li key={p}>{p}</li>)}</ul></div></div>}
            <div role="group" aria-label="Part" className="mb-5 flex flex-wrap gap-2">{Object.entries(tabs).map(([k, l]) => <button key={k} type="button" aria-pressed={tab === k} onClick={() => setTab(k as keyof typeof tabs)} className={cx('min-h-11 rounded-ctl border-[1.5px] px-4 font-medium', tab === k ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}>{l}</button>)}</div>

            {tab === 'questions' && (
                <div className="space-y-5">
                    <div className="panel grid gap-5 p-5 sm:p-6 lg:grid-cols-[300px_1fr]"><Field label="Name" maxLength={60} value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} /><Field label="Introduction" maxLength={300} value={d.intro} onChange={(e) => set({ intro: e.target.value })} /></div>
                    <ol className="panel divide-y divide-line">{d.questions.map((q, n) => (
                        <li key={q.id}>
                            <div className="flex items-center px-3 sm:px-4"><button type="button" aria-expanded={open === q.id} onClick={() => setOpen(open === q.id ? null : q.id)} className="min-h-16 min-w-0 flex-1 px-2 py-3 text-left"><span className="block font-semibold text-navy">{n + 1}. {q.text || 'New question'}</span><span className="block text-sm text-muted">{kinds[q.type]}{q.area ? `, scores ${areas[q.area].toLowerCase()}` : ', not scored'}{q.showIf.question && ', depends on an earlier answer'}{q.sectors.length > 0 && `, only for ${q.sectors.map((s) => sectors.find((x) => x.slug === s)?.name).join(', ')}`}</span></button>
                                <button type="button" aria-label={`Move question ${n + 1} up`} disabled={!n} onClick={() => swap(n, n - 1)} className="grid size-11 place-items-center disabled:opacity-25"><ArrowUp size={18} /></button><button type="button" aria-label={`Move question ${n + 1} down`} disabled={n === d.questions.length - 1} onClick={() => swap(n, n + 1)} className="grid size-11 place-items-center disabled:opacity-25"><ArrowDown size={18} /></button></div>
                            {open === q.id && <QuestionForm q={q} before={d.questions.slice(0, n).filter((x) => x.type === 'choice')} areas={areas} sectors={sectors} set={(p) => edit(q.id, p)} remove={() => { setOpen(null); set({ questions: d.questions.filter((x) => x.id !== q.id) }); }} />}
                        </li>
                    ))}</ol>
                    <Button kind="line" disabled={d.questions.length >= 20} onClick={() => { const q: FullQ = { id: newId(), type: 'choice', text: '', help: '', required: true, area: 'price', options: [{ id: 'a', label: '', points: 100 }, { id: 'b', label: '', points: 0 }], bands: [], min: 0, max: 100, unit: '', sectors: [], showIf: { question: '', options: [] } }; set({ questions: [...d.questions, q] }); setOpen(q.id); }}><Plus size={18} aria-hidden />Add a question</Button>
                </div>
            )}
            {tab === 'scoring' && (
                <div className="space-y-5">
                    <p className={cx('font-medium', total === 100 ? 'text-green' : 'text-red')} role="status">{total === 100 ? 'The five weights add up to 100.' : `The weights add up to ${total}. They must add up to 100.`}</p>
                    {Object.entries(areas).map(([k, l]) => { const a = d.areas[k]; const put = (p: object) => set({ areas: { ...d.areas, [k]: { ...a, ...p } } }); return <section key={k} className="panel grid gap-5 p-5 sm:p-6 lg:grid-cols-[150px_1fr_1fr]"><Field label={`${l} weight`} type="number" min={0} max={100} value={a.weight} onChange={(e) => put({ weight: Number(e.target.value) })} /><Area label="If this is the biggest gap, say" rows={2} maxLength={300} value={a.gap} onChange={(e) => put({ gap: e.target.value })} /><Area label="What to do this week" rows={2} maxLength={300} value={a.action} onChange={(e) => put({ action: e.target.value })} /></section>; })}
                    <section className="panel p-5 sm:p-6"><h2 className="mb-4 text-lg">Score levels</h2><div className="space-y-5">{d.bands.map((b, n) => { const put = (p: object) => set({ bands: d.bands.map((x, i) => (i === n ? { ...x, ...p } : x)) }); return <div key={n} className="grid gap-5 lg:grid-cols-[110px_200px_1fr]"><Field label="From" type="number" min={0} max={100} disabled={!n} value={b.from} onChange={(e) => put({ from: Number(e.target.value) })} /><Field label="Name" maxLength={40} value={b.label} onChange={(e) => put({ label: e.target.value })} /><Field label="What it means" maxLength={240} value={b.text} onChange={(e) => put({ text: e.target.value })} /></div>; })}</div></section>
                </div>
            )}
            {tab === 'value' && <ValueForm d={d} set={(p) => set({ value: { ...d.value, ...p } })} />}

            <Dialog open={trying} onClose={() => setTrying(false)} title={`Try the ${c.name}`} wide><Try id={c.id} d={d} sectors={sectors} /></Dialog>
            <Dialog open={approving} onClose={() => setApproving(false)} title="Approve this scoring"><Approve check={c} done={() => setApproving(false)} /></Dialog>
        </HqLayout>
    );
}

function QuestionForm({ q, before, areas, sectors, set, remove }: { q: FullQ; before: FullQ[]; areas: Record<string, string>; sectors: { slug: string; name: string }[]; set: (p: Partial<FullQ>) => void; remove: () => void }) {
    const dep = before.find((x) => x.id === q.showIf.question);
    const free = () => { const used = q.options.map((o) => o.id); return 'abcdefghijklmnop'.split('').find((x) => !used.includes(x)) ?? newId(); };
    return (
        <div className="space-y-5 bg-wash px-5 py-5 sm:px-6">
            <div className="grid gap-5 lg:grid-cols-[1fr_250px_170px]"><Field label="Question" maxLength={160} value={q.text} onChange={(e) => set({ text: e.target.value })} /><Select label="Answer type" value={q.type} onChange={(e) => set({ type: e.target.value as Q['type'] })}>{Object.entries(kinds).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select><Select label="Scores" value={q.area} onChange={(e) => set({ area: e.target.value })}><option value="">Nothing</option>{Object.entries(areas).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select></div>
            <Field label="Help under the question" optional maxLength={240} value={q.help} onChange={(e) => set({ help: e.target.value })} />
            {q.type === 'choice' ? (
                <fieldset><legend className="font-semibold">Answers and points</legend><p className="mb-3 text-sm text-muted">100 means no gap. 0 means a big gap.</p><div className="space-y-3">{q.options.map((o, n) => { const put = (p: object) => set({ options: q.options.map((x, i) => (i === n ? { ...x, ...p } : x)) }); return <div key={o.id} className="grid grid-cols-[1fr_84px_44px] gap-2"><input aria-label={`Answer ${n + 1}`} className="field" maxLength={120} value={o.label} onChange={(e) => put({ label: e.target.value })} /><input aria-label={`Points for answer ${n + 1}`} type="number" min={0} max={100} className="field" value={o.points} onChange={(e) => put({ points: Number(e.target.value) })} /><button type="button" aria-label={`Remove answer ${n + 1}`} disabled={q.options.length <= 2} onClick={() => set({ options: q.options.filter((_, i) => i !== n) })} className="grid size-11 place-items-center disabled:opacity-25"><Trash2 size={18} /></button></div>; })}</div><Button small kind="line" className="mt-3" disabled={q.options.length >= 8} onClick={() => set({ options: [...q.options, { id: free(), label: '', points: 50 }] })}>Add an answer</Button></fieldset>
            ) : (
                <>
                    <div className="grid grid-cols-2 gap-5 sm:grid-cols-3"><Field label="Lowest" type="number" value={q.min} onChange={(e) => set({ min: Number(e.target.value) })} /><Field label="Highest" type="number" value={q.max} onChange={(e) => set({ max: Number(e.target.value) })} /><Field label="Unit" optional maxLength={20} placeholder="%" value={q.unit} onChange={(e) => set({ unit: e.target.value })} /></div>
                    {q.area && <fieldset><legend className="font-semibold">Points by number</legend><div className="mt-2 space-y-3">{q.bands.map((b, n) => { const put = (p: object) => set({ bands: q.bands.map((x, i) => (i === n ? { ...x, ...p } : x)) }); return <div key={n} className="flex flex-wrap items-center gap-2">From <input aria-label={`From, row ${n + 1}`} type="number" className="field w-28!" value={b.from} onChange={(e) => put({ from: Number(e.target.value) })} /> give <input aria-label={`Points, row ${n + 1}`} type="number" min={0} max={100} className="field w-24!" value={b.points} onChange={(e) => put({ points: Number(e.target.value) })} /> points<button type="button" aria-label={`Remove row ${n + 1}`} onClick={() => set({ bands: q.bands.filter((_, i) => i !== n) })} className="grid size-11 place-items-center"><Trash2 size={18} /></button></div>; })}</div><Button small kind="line" className="mt-3" disabled={q.bands.length >= 8} onClick={() => set({ bands: [...q.bands, { from: q.bands.length ? q.bands[q.bands.length - 1].from + 10 : q.min, points: 50 }] })}>Add a row</Button></fieldset>}
                </>
            )}
            <details><summary className="min-h-11 font-semibold text-blue">Who sees this question</summary><div className="mt-2 grid gap-5 lg:grid-cols-2">
                <div><Select label="Show it only after an earlier answer" value={q.showIf.question} onChange={(e) => set({ showIf: { question: e.target.value, options: [] } })}><option value="">Show it to everyone</option>{before.map((x) => <option key={x.id} value={x.id}>{x.text}</option>)}</Select>{dep && <fieldset className="mt-2"><legend className="text-sm text-muted">When the answer is</legend>{dep.options.map((o) => <Tick key={o.id} checked={q.showIf.options.includes(o.id)} onChange={(e) => set({ showIf: { question: dep.id, options: e.target.checked ? [...q.showIf.options, o.id] : q.showIf.options.filter((x) => x !== o.id) } })}>{o.label}</Tick>)}</fieldset>}</div>
                <fieldset><legend className="font-semibold">Only for these sectors</legend><p className="text-sm text-muted">Tick none to show it to every sector.</p>{sectors.map((s) => <Tick key={s.slug} checked={q.sectors.includes(s.slug)} onChange={(e) => set({ sectors: e.target.checked ? [...q.sectors, s.slug] : q.sectors.filter((x) => x !== s.slug) })}>{s.name}</Tick>)}</fieldset>
            </div></details>
            <div className="flex flex-wrap items-center justify-between gap-3"><Tick checked={q.required} onChange={(e) => set({ required: e.target.checked })}>People must answer this</Tick><button type="button" onClick={remove} className="min-h-11 font-semibold text-red underline underline-offset-3">Remove this question</button></div>
        </div>
    );
}

function ValueForm({ d, set }: { d: Def; set: (p: Partial<Def['value']>) => void }) {
    const v = d.value;
    const pick = (label: string, key: 'base' | 'spent' | 'done', type: string) => <Select label={label} value={v[key]} onChange={(e) => set({ [key]: e.target.value })}><option value="">Choose a question</option>{d.questions.filter((q) => q.type === type).map((q) => <option key={q.id} value={q.id}>{q.text}</option>)}</Select>;
    return (
        <div className="panel space-y-5 p-5 sm:p-6">
            <Select label="How is it worked out?" help="It shows only when the person gave the numbers it needs." value={v.kind} onChange={(e) => set({ kind: e.target.value })}><option value="none">No rand estimate</option><option value="percent">A percentage of a rand answer</option><option value="product">A rand answer multiplied by a slider</option><option value="project">Extra project cost, from money spent and work finished</option></Select>
            {v.kind !== 'none' && <>
                <div className="grid gap-5 lg:grid-cols-3">{pick('Rand question', 'base', 'money')}{v.kind === 'product' && <>{pick('Multiplied by', 'spent', 'slider')}<Field label="Times a year" type="number" min={1} max={366} value={v.times} onChange={(e) => set({ times: Number(e.target.value) })} /></>}{v.kind !== 'project' ? <><Field label="Low percentage" type="number" step="0.1" value={v.low} onChange={(e) => set({ low: Number(e.target.value) })} /><Field label="High percentage" type="number" step="0.1" value={v.high} onChange={(e) => set({ high: Number(e.target.value) })} /></> : <>{pick('Money spent', 'spent', 'slider')}{pick('Work finished', 'done', 'slider')}</>}</div>
                {v.kind === 'project' && <p className="text-muted">Low: budget × (spent − finished). High: budget × (spent ÷ finished − 1).</p>}
                <Field label="Heading" maxLength={120} value={v.title} onChange={(e) => set({ title: e.target.value })} /><Area label="Explanation" rows={2} maxLength={300} value={v.text} onChange={(e) => set({ text: e.target.value })} />
                <Area label="What it assumes" help="One on each line." rows={4} value={v.assumptions.join('\n')} onChange={(e) => set({ assumptions: e.target.value.split('\n') })} />
            </>}
        </div>
    );
}

function Try({ id, d, sectors }: { id: number; d: Def; sectors: { slug: string; name: string }[] }) {
    const [r, setR] = useState<Result | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const done = async (answers: Answers, sector: string) => {
        setBusy(true); setError('');
        const x = await send<{ result: Result }>('POST', `/hq/checks/${id}/try`, { definition: d, answers, sector: sector || null });
        setBusy(false);
        if (x.ok) setR(x.data.result); else setError(Object.values(x.data.errors ?? {})[0]?.[0] ?? 'That did not work. Try again.');
    };
    if (r) return <div className="space-y-8"><ScoreCard r={r} /><p>{r.band.text}</p><Findings r={r} /><Button kind="line" onClick={() => setR(null)}>Try other answers</Button></div>;
    return <div><p className="mb-6 text-muted">This uses your draft, saved or not. Nothing is recorded.</p><Runner questions={d.questions} sectors={sectors} onDone={done} busy={busy} error={error} /></div>;
}

function Approve({ check, done }: { check: Props['check']; done: () => void }) {
    const f = useForm({ role: '', sure: false });
    const e = f.errors as Record<string, string>;
    return (
        <form className="space-y-5" onSubmit={(x) => { x.preventDefault(); f.transform((d) => ({ ...d, revision: check.revision })); f.post(`/hq/checks/${check.id}/approve`, { preserveScroll: true, onSuccess: done }); }}>
            <p>This becomes version {(check.version?.number ?? 0) + 1}. It can never be changed, and older results keep the version they used.</p>
            <Field label="What qualifies you to approve it?" placeholder="Pricing specialist, 12 years" required value={f.data.role} onChange={(x) => f.setData('role', x.target.value)} error={e.role} />
            <Tick checked={f.data.sure} onChange={(x) => f.setData('sure', x.target.checked)} error={e.sure}>I have tried it, and the questions, points and advice are sound</Tick>
            {e.approve && <p role="alert" className="font-medium text-red">{e.approve}</p>}
            <Button type="submit" busy={f.processing} className="w-full">Approve version {(check.version?.number ?? 0) + 1}</Button>
        </form>
    );
}
