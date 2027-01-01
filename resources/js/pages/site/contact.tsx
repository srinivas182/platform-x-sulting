import { EnquiryForm, Hero, Wide } from '@/components/site/parts';
import type { Choice } from '@/components/site/types';
import SiteLayout from '@/layouts/site';
import { useShared } from '@/lib/shared';

export default function Contact({ choices }: { choices: Choice[] }) {
    const { brand } = useShared();
    return (
        <SiteLayout>
            <Hero title="What is worrying you?" text="A few lines are enough. You do not need to know which service you need." />
            <Wide className="grid gap-x-20 gap-y-10 py-14 lg:grid-cols-[1fr_300px]"><div className="relative"><EnquiryForm choices={choices} /></div><aside><h2 className="text-xl">What happens next</h2><ol className="mt-4 list-decimal space-y-2.5 pl-5"><li>A senior person reads it.</li><li>We reply with a question or two, or a time to talk.</li><li>If we are not the right people, we say so.</li></ol><h2 className="mt-8 text-xl">Prefer email?</h2><p className="mt-2"><a className="link break-all" href={`mailto:${brand.email}`}>{brand.email}</a></p></aside></Wide>
        </SiteLayout>
    );
}
