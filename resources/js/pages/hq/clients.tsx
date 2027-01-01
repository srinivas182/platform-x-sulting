import { ButtonLink, cx, Empty, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { useShared } from '@/lib/shared';
import { Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';

type R = { id: number; name: string; line: string; contact: string | null; public: boolean; open: number; market: boolean };
type Props = { rows: { data: R[]; prev_page_url: string | null; next_page_url: string | null; total: number }; filters: { q?: string; tab?: string; public?: string }; suspects: number };

export default function Clients({ rows, filters, suspects }: Props) {
    const { me } = useShared();
    const people = filters.tab === 'people';
    const [q, setQ] = useState(filters.q ?? '');
    const go = (p: Record<string, string>) => router.get('/hq/clients', Object.fromEntries(Object.entries({ ...filters, q, ...p }).filter(([, v]) => v)) as Record<string, string>, { preserveState: true });
    return (
        <HqLayout title="Clients" lead="Every company and person you know, in one place." action={me?.can.includes('leads.transfer') && <ButtonLink kind="line" href="/hq/transfer">Import or download</ButtonLink>}>
            {suspects > 0 && me?.can.includes('leads.edit') && <p className="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-ctl bg-gold-wash p-4 text-gold-deep"><span>{suspects === 1 ? 'Two records look the same.' : `${suspects} pairs of records look the same.`}</span><Link href="/hq/duplicates" className="font-semibold underline underline-offset-3">Check them</Link></p>}
            <div className="mb-5 flex flex-wrap gap-3"><div role="group" aria-label="Show" className="flex gap-2">{([['', 'Companies'], ['people', 'People']] as const).map(([k, l]) => <button key={k} type="button" aria-pressed={(filters.tab === 'people') === (k === 'people')} onClick={() => go({ tab: k, public: '' })} className={cx('min-h-11 rounded-ctl border-[1.5px] px-4 font-medium', people === (k === 'people') ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}>{l}</button>)}</div>
                <form role="search" className="relative min-w-0 flex-1 basis-60" onSubmit={(e) => { e.preventDefault(); go({}); }}><Search size={18} className="absolute top-3.5 left-3.5 text-muted" aria-hidden /><input aria-label={people ? 'Find a person' : 'Find a company'} placeholder={people ? 'Name, email, phone or company' : 'Company name'} className="field pl-10" value={q} onChange={(e) => setQ(e.target.value)} /></form>
                {!people && <label className="flex min-h-11 items-center gap-2.5"><input type="checkbox" className="size-5 accent-blue" checked={!!filters.public} onChange={(e) => go({ public: e.target.checked ? '1' : '' })} />Public sector only</label>}</div>
            {rows.data.length ? <ul className="panel divide-y divide-line">{rows.data.map((r) => <li key={r.id}><Link href={`/hq/clients/${people ? 'people' : 'companies'}/${r.id}`} className="group grid gap-x-6 gap-y-1 px-5 py-4 hover:bg-wash sm:px-6 md:grid-cols-[1fr_260px_auto] md:items-center"><span className="min-w-0"><b className="font-semibold text-navy group-hover:underline">{r.name}</b><span className="block text-sm text-muted">{r.line || (people ? 'No company yet' : 'Sector and size not known')}</span></span><span className="text-sm break-all">{r.contact}</span><span className="flex flex-wrap gap-1.5 md:justify-end">{r.open > 0 && <Tag tone="info">{r.open === 1 ? '1 open lead' : `${r.open} open leads`}</Tag>}{r.public && <Tag>Public sector</Tag>}{people && r.market && <Tag tone="good">May receive marketing</Tag>}</span></Link></li>)}</ul>
                : <Empty title={filters.q || filters.public ? 'Nothing matches' : people ? 'No people yet' : 'No companies yet'}>{filters.q || filters.public ? 'Try another word.' : 'People and companies from the website are added here by themselves.'}</Empty>}
            {(rows.prev_page_url || rows.next_page_url) && <nav aria-label="Pages" className="mt-5 flex justify-between">{rows.prev_page_url ? <Link className="btn btn-line btn-sm" href={rows.prev_page_url}>Back</Link> : <span />}{rows.next_page_url && <Link className="btn btn-line btn-sm" href={rows.next_page_url}>More</Link>}</nav>}
        </HqLayout>
    );
}
