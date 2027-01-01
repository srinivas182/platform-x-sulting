import { ButtonLink, cx, Empty, Tag } from '@/components/ui';
import { Stages, type Sum, SumRows, type Work } from '@/components/work';
import HqLayout from '@/layouts/hq';
import { day, useShared } from '@/lib/shared';
import { Link } from '@inertiajs/react';

type Props = { list: { data: (Work & { confirmed: number; late: boolean })[]; prev_page_url: string | null; next_page_url: string | null }; sums: Sum[]; show: string; stages: Record<string, string> };

export default function WorkList({ list, sums, show, stages }: Props) {
    const { me } = useShared();
    return (
        <HqLayout title="Client work" lead="Work opens by itself when a client signs. Value counts only when the client confirms it." action={me?.can.includes('engagements.manage') && <ButtonLink kind="line" href="/hq/work-plans">Work plans</ButtonLink>}>
            {sums.some((r) => r.found > 0) && <div className="mb-6"><h2 className="mb-3 text-lg">Value for clients</h2><SumRows rows={sums.filter((r) => r.found > 0)} /></div>}
            <nav aria-label="Filter" className="mb-5 flex gap-2">{[['', 'Open'], ['closed', 'Finished']].map(([k, l]) => <Link key={k} href={k ? `/hq/engagements?show=${k}` : '/hq/engagements'} aria-current={show === k ? 'true' : undefined} className={cx('flex min-h-11 items-center rounded-ctl border-[1.5px] px-4 font-medium', show === k ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}>{l}</Link>)}</nav>
            {list.data.length ? <ul className="space-y-4">{list.data.map((w) => <li key={w.id} className="panel p-5 sm:p-6"><div className="mb-4 flex flex-wrap items-start justify-between gap-x-6 gap-y-2"><div className="min-w-0"><h2 className="text-lg"><Link href={`/hq/engagements/${w.id}`} className="hover:underline">{w.title}</Link></h2><p className="text-sm text-muted">{w.client}, {w.reference}. {w.owner ? `Led by ${w.owner}` : ''}</p></div><div className="flex flex-wrap items-center gap-2">{!w.owner && <Tag tone="warn">Needs a lead</Tag>}{w.late && <Tag tone="bad">Late</Tag>}{w.confirmed > 0 && <Tag tone="good">{w.confirmed === 1 ? 'One result confirmed' : `${w.confirmed} results confirmed`}</Tag>}{w.due && !w.closed && <span className="text-sm text-muted">Finish by {day(w.due)}</span>}</div></div><Stages stages={stages} now={w.stage} /></li>)}</ul> : <Empty title={show ? 'Nothing is finished yet' : 'No open work'}>{show ? 'Closed work appears here, with the value the client confirmed.' : me?.can.includes('engagements.view') ? 'When a client signs a proposal, the work opens here with its plan.' : 'Work appears here when someone adds you to the team.'}</Empty>}
            {(list.prev_page_url || list.next_page_url) && <nav aria-label="Pages" className="mt-5 flex justify-between">{list.prev_page_url ? <Link className="btn btn-line btn-sm" href={list.prev_page_url}>Newer</Link> : <span />}{list.next_page_url && <Link className="btn btn-line btn-sm" href={list.next_page_url}>Older</Link>}</nav>}
        </HqLayout>
    );
}
