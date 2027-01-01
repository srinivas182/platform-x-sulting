import { Button, cx, Empty, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, dayTime } from '@/lib/shared';
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

type Side = { id: number; name: string; since: string; facts: Record<string, string | null> };
type Pair = { type: 'person' | 'company'; reason: string; a: Side; b: Side };

export default function Duplicates({ pairs, merges }: { pairs: Pair[]; merges: { id: number; text: string; by: string; when: string }[] }) {
    const errors = usePage().props.errors as Record<string, string>;
    return (
        <HqLayout title="Records that look the same" lead={<><Link href="/hq/clients" className="link">Clients</Link>. Merging keeps every message, call and file. You can undo it.</>}>
            {errors.merge && <p role="alert" className="mb-5 rounded-ctl bg-red-wash p-4 font-medium text-red">{errors.merge}</p>}
            {pairs.length ? <ul className="space-y-5">{pairs.map((p) => <One key={`${p.type}${p.a.id}-${p.b.id}`} p={p} />)}</ul> : <Empty title="Nothing looks the same">We compare names, phone numbers and web addresses each time you open this page.</Empty>}
            {merges.length > 0 && <section className="panel mt-8 px-5 pt-5 sm:px-6"><h2 className="text-xl">Merged</h2><ul className="mt-2 divide-y divide-line">{merges.map((m) => <li key={m.id} className="flex flex-wrap items-center justify-between gap-3 py-3"><span>{m.text}<span className="block text-sm text-muted">{m.by}, {dayTime(m.when)}</span></span><Button small kind="line" onClick={() => router.post(`/hq/duplicates/${m.id}/undo`, {}, { preserveScroll: true })}>Undo<span className="sr-only"> {m.text}</span></Button></li>)}</ul></section>}
        </HqLayout>
    );
}

function One({ p }: { p: Pair }) {
    const [keep, setKeep] = useState(p.a.id);
    const gone = keep === p.a.id ? p.b : p.a;
    return (
        <li className="panel p-5 sm:p-6"><div className="mb-4 flex flex-wrap items-center gap-3"><h2 className="text-lg">{p.reason}</h2><Tag>{p.type === 'person' ? 'People' : 'Companies'}</Tag></div>
            <fieldset><legend className="mb-2 text-muted">Which one should stay?</legend><div className="grid gap-4 md:grid-cols-2">{[p.a, p.b].map((s) => <label key={s.id} className={cx('block cursor-pointer rounded-ctl border-[1.5px] p-4', keep === s.id ? 'border-navy bg-wash' : 'border-field')}><span className="flex items-center gap-3"><input type="radio" name={`k${p.type}${p.a.id}-${p.b.id}`} checked={keep === s.id} onChange={() => setKeep(s.id)} className="size-5 accent-blue" /><b className="font-display font-semibold text-navy">{s.name}</b></span><dl className="mt-3 space-y-1 text-sm">{Object.entries(s.facts).map(([k, v]) => <div key={k} className="flex justify-between gap-4"><dt className="text-muted">{k}</dt><dd className="text-right break-all">{v ?? 'Not known'}</dd></div>)}<div className="flex justify-between"><dt className="text-muted">Since</dt><dd>{day(s.since)}</dd></div></dl></label>)}</div></fieldset>
            <div className="mt-5 flex flex-wrap gap-3"><Button kind="line" onClick={() => router.post('/hq/duplicates/merge', { type: p.type, keep, gone: gone.id }, { preserveScroll: true })}>Merge them</Button><Button kind="line" onClick={() => router.post('/hq/duplicates/different', { type: p.type, a: p.a.id, b: p.b.id }, { preserveScroll: true })}>They are different</Button></div></li>
    );
}
