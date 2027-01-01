import { Heading, Hero, ServiceRow, Wide } from '@/components/site/parts';
import { type Problem, tint } from '@/components/site/types';
import { ButtonLink } from '@/components/ui';
import SiteLayout from '@/layouts/site';

export default function Services({ problems }: { problems: Problem[] }) {
    return (
        <SiteLayout>
            <Hero title="What needs fixing first?" text="Choose the question that sounds like yours. Each one starts with a small, fixed first step." />
            <Wide className="py-12 sm:py-16">
                {problems.length === 0 && <div className="max-w-xl"><Heading title="Our services open soon" text="Tell us what you need now, and a senior person will reply." /><div className="mt-6"><ButtonLink href="/contact">Talk to us</ButtonLink></div></div>}
                {problems.map((p) => <section key={p.id} id={p.id} className="mb-12 grid gap-x-10 gap-y-4 lg:grid-cols-[250px_1fr]"><h2 className="h-fit border-t-[7px] pt-4 text-2xl" style={{ borderColor: tint[p.id] }}>{p.label}</h2><ul>{p.services.map((s) => <ServiceRow key={s.code} s={s} />)}</ul></section>)}
            </Wide>
        </SiteLayout>
    );
}
