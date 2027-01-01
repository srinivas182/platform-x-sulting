import { CheckList, Hero, Wide } from '@/components/site/parts';
import type { CheckCard } from '@/components/site/types';
import { ButtonLink } from '@/components/ui';
import SiteLayout from '@/layouts/site';

export default function Checks({ checks }: { checks: CheckCard[] }) {
    return (
        <SiteLayout>
            <Hero title="Get an honest answer in a few minutes" text="Choose a question. You see your score and the first thing to fix before we ask who you are." />
            <Wide className="py-10 sm:py-14">{checks.length ? <CheckList checks={checks} /> : <div className="max-w-xl"><h2 className="text-2xl">Our checks open soon</h2><p className="mt-2 mb-6 text-lg text-muted">A specialist is approving the scoring. Until then, tell us what is worrying you.</p><ButtonLink href="/contact">Talk to us</ButtonLink></div>}</Wide>
        </SiteLayout>
    );
}
