import { ButtonLink, cx, Empty, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, rand, useShared } from '@/lib/shared';
import { Link } from '@inertiajs/react';

export type P = { id: number; reference: string; title: string; status: string; name: string; company: string | null; leadId: number; value: number; by: string; sent: string | null; until: string | null; opened: string | null; opens: number; updated: string };
export const tone = { draft: 'plain', review: 'warn', sent: 'info', accepted: 'good', declined: 'bad', expired: 'plain' } as const;
type Props = { proposals: { data: P[]; prev_page_url: string | null; next_page_url: string | null }; counts: Record<string, number>; open: number; statuses: Record<string, string>; status: string };

export default function Proposals({ proposals, counts, open, statuses, status }: Props) {
    const { me } = useShared();
    const all = Object.values(counts).reduce((a, b) => a + b, 0);
    return (
        <HqLayout title="Proposals" lead={open > 0 ? `${rand(open)} is with clients now, excluding VAT.` : 'Start one from a lead. It is filled in for you.'} action={me?.can.includes('proposals.approve') && <ButtonLink kind="line" href="/hq/proposal-templates">Templates and terms</ButtonLink>}>
            <nav aria-label="Filter" className="mb-5 flex flex-wrap gap-2">{[['', `All (${all})`], ...Object.entries(statuses).map(([k, l]) => [k, `${l} (${counts[k] ?? 0})`])].map(([k, l]) => <Link key={k} href={k ? `/hq/proposals?status=${k}` : '/hq/proposals'} aria-current={status === k ? 'true' : undefined} className={cx('flex min-h-11 items-center rounded-ctl border-[1.5px] px-4 font-medium', status === k ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}>{l}</Link>)}</nav>
            {proposals.data.length ? <ul className="panel divide-y divide-line">{proposals.data.map((p) => <li key={p.id}><Link href={`/hq/proposals/${p.id}`} className="group grid gap-x-6 gap-y-1.5 px-5 py-4 hover:bg-wash sm:px-6 md:grid-cols-[1fr_150px_240px] md:items-center"><span className="min-w-0"><b className="font-semibold text-navy group-hover:underline">{p.title}</b><span className="block text-sm text-muted">{p.company ?? p.name}, {p.reference}</span></span><span className="font-display font-semibold text-navy">{rand(p.value)}</span><span className="flex flex-wrap items-center gap-2 text-sm"><Tag tone={tone[p.status as keyof typeof tone]}>{statuses[p.status]}</Tag>{p.status === 'sent' && <span className="text-muted">{p.opened ? `Opened ${p.opens === 1 ? 'once' : `${p.opens} times`}` : 'Not opened yet'}{p.until && `, until ${day(p.until)}`}</span>}</span></Link></li>)}</ul> : <Empty title={status ? 'Nothing here' : 'No proposals yet'} action={!status && <ButtonLink kind="line" href="/hq/leads">Open leads</ButtonLink>}>{status ? 'Choose another group above.' : 'Open a lead and choose Write a proposal. The service, price and terms are filled in for you.'}</Empty>}
            {(proposals.prev_page_url || proposals.next_page_url) && <nav aria-label="Pages" className="mt-5 flex justify-between">{proposals.prev_page_url ? <Link className="btn btn-line btn-sm" href={proposals.prev_page_url}>Newer</Link> : <span />}{proposals.next_page_url && <Link className="btn btn-line btn-sm" href={proposals.next_page_url}>Older</Link>}</nav>}
        </HqLayout>
    );
}
