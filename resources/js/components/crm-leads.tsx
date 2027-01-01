import { heatOf, Score } from '@/components/crm';
import { Tag } from '@/components/ui';
import { rand } from '@/lib/shared';
import { Link } from '@inertiajs/react';

export type Row = { id: number; reference: string; name: string; service: string | null; stage: string; open: boolean; won: boolean; score: number; owner: string | null; value: number | null };
export function LeadRows({ leads, who }: { leads: Row[]; who?: boolean }) {
    return <section className="panel px-5 pt-5 sm:px-6"><h2 className="text-xl">Leads and work</h2>{leads.length ? <ul className="mt-2 divide-y divide-line">{leads.map((l) => <li key={l.id}><Link href={`/hq/leads/${l.id}`} className="group flex flex-wrap items-center gap-x-5 gap-y-2 py-4"><span className="min-w-0 flex-1 basis-56"><b className="font-semibold text-navy group-hover:underline">{l.service ?? 'Service not chosen'}</b><span className="block text-sm text-muted">{[who && l.name, l.owner ?? 'Nobody owns this yet', l.value !== null && rand(l.value), l.reference].filter(Boolean).join(', ')}</span></span><Tag tone={l.won ? 'good' : l.open ? 'info' : 'plain'}>{l.stage}</Tag>{l.open && <Score score={l.score} h={heatOf(l.score)} />}</Link></li>)}</ul> : <p className="mt-2 pb-5 text-muted">No leads yet.</p>}</section>;
}
