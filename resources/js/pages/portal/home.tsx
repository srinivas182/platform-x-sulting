import { Stages, type Work } from '@/components/work';
import { Empty } from '@/components/ui';
import PortalLayout from '@/layouts/portal';
import { day } from '@/lib/shared';
import { Link } from '@inertiajs/react';

export default function Home({ list, stages }: { list: (Work & { side: string })[]; stages: Record<string, string> }) {
    return (
        <PortalLayout title="My work">
            {list.length ? <ul className="space-y-4">{list.map((w) => <li key={w.id} className="panel p-5 sm:p-6"><h2 className="text-xl"><Link href={`/portal/${w.id}`} className="hover:underline">{w.title}</Link></h2><p className="mb-4 text-muted">{w.side === 'partner' ? `For ${w.client}` : w.owner ? `Led by ${w.owner}` : 'We are choosing who leads it'}{w.closed ? `. Finished ${day(w.closed)}` : ''}</p><Stages stages={stages} now={w.stage} /></li>)}</ul> : <Empty title="There is no open work here">Work you are part of appears here. If you expected something, write to us at the address below.</Empty>}
        </PortalLayout>
    );
}
