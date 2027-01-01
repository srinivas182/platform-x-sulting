import { Button, Empty, Field, Select, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { dayTime } from '@/lib/shared';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

type Entry = { id: number; when: string; who: string; area: string; summary: string; changes: Record<string, { from: unknown; to: unknown }> | null; money: boolean };
type Props = { entries: { data: Entry[]; prev_page_url: string | null; next_page_url: string | null; total: number; current_page: number; last_page: number }; filters: { q?: string; area?: string; from?: string; to?: string }; areas: string[] };
const show = (v: unknown) => (v === null || v === undefined || v === '' ? 'nothing' : Array.isArray(v) ? v.join(', ') : typeof v === 'object' ? JSON.stringify(v) : String(v));

export default function History({ entries, filters, areas }: Props) {
    const [f, setF] = useState({ q: filters.q ?? '', area: filters.area ?? '', from: filters.from ?? '', to: filters.to ?? '' });
    const used = Object.fromEntries(Object.entries(f).filter(([, v]) => v));
    const any = Object.values(filters).some(Boolean);
    return (
        <HqLayout title="History" lead="Every important action, kept for good. Nobody can edit or delete it, including administrators." action={<a href={`/hq/history/export?${new URLSearchParams(used)}`} className="btn btn-line">Download as a spreadsheet</a>}>
            <form className="panel mb-6 grid items-end gap-4 p-5 sm:grid-cols-2 xl:grid-cols-[1.6fr_1fr_1fr_1fr_auto]" onSubmit={(e) => { e.preventDefault(); router.get('/hq/history', used, { preserveState: true }); }}>
                <Field label="Find" placeholder="A name or a word" value={f.q} onChange={(e) => setF({ ...f, q: e.target.value })} />
                <Select label="Area" value={f.area} onChange={(e) => setF({ ...f, area: e.target.value })}><option value="">All areas</option>{areas.map((a) => <option key={a}>{a}</option>)}</Select>
                <Field label="From" type="date" value={f.from} onChange={(e) => setF({ ...f, from: e.target.value })} />
                <Field label="To" type="date" value={f.to} onChange={(e) => setF({ ...f, to: e.target.value })} />
                <Button type="submit">Show</Button>
            </form>
            {entries.data.length === 0 ? <Empty title={any ? 'Nothing matches' : 'No history yet'} action={any && <Link href="/hq/history" className="btn btn-line">Clear the filters</Link>}>{any ? 'Try fewer filters or a wider date range.' : 'The first change will show here.'}</Empty> : (
                <ol className="panel divide-y divide-line px-5 sm:px-6">{entries.data.map((e) => (
                    <li key={e.id} className="py-4">
                        <div className="flex flex-wrap items-baseline gap-x-4 gap-y-1"><p className="flex-1 basis-64 font-medium">{e.summary}</p>{e.money && <Tag tone="info">Money</Tag>}<Tag>{e.area}</Tag></div>
                        <p className="mt-0.5 text-sm text-muted">{e.who}, {dayTime(e.when)}</p>
                        {e.changes && <dl className="mt-2 space-y-1 text-sm">{Object.entries(e.changes).map(([k, c]) => <div key={k}><dt className="inline font-semibold">{k}: </dt><dd className="inline break-words">{c.from === null ? show(c.to) : <>from <s className="text-muted">{show(c.from)}</s> to <b>{show(c.to)}</b></>}</dd></div>)}</dl>}
                    </li>
                ))}</ol>
            )}
            {entries.last_page > 1 && <nav aria-label="Pages" className="mt-5 flex items-center justify-between gap-4">{entries.prev_page_url ? <Link href={entries.prev_page_url} className="btn btn-line btn-sm">Newer</Link> : <span />}<span className="text-sm text-muted">Page {entries.current_page} of {entries.last_page}</span>{entries.next_page_url ? <Link href={entries.next_page_url} className="btn btn-line btn-sm">Older</Link> : <span />}</nav>}
        </HqLayout>
    );
}
