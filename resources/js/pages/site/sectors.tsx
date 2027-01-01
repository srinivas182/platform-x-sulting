import { Hero, Wide } from '@/components/site/parts';
import type { Sector } from '@/components/site/types';
import SiteLayout from '@/layouts/site';
import { Link } from '@inertiajs/react';

export default function Sectors({ sectors }: { sectors: Sector[] }) {
    return (
        <SiteLayout>
            <Hero title="What we learn in one industry often fixes a problem in another" text="Find your sector to see the signs we look for and where to start." />
            <Wide className="py-12 sm:py-16"><ul>{sectors.map((s) => <li key={s.href}><Link href={s.href} className="group grid gap-x-10 gap-y-1 border-t border-line py-6 md:grid-cols-[360px_1fr]"><span className="font-display text-xl font-semibold text-navy group-hover:underline">{s.name}</span><span className="text-lg">{s.summary}</span></Link></li>)}</ul></Wide>
        </SiteLayout>
    );
}
