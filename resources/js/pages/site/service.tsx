import { Questions } from '@/components/site/blocks';
import { EnquiryForm, Heading, Hero, Made, ServiceRow, Wide } from '@/components/site/parts';
import type { Card, Choice } from '@/components/site/types';
import { Brackets, ButtonLink, Tag } from '@/components/ui';
import SiteLayout from '@/layouts/site';
import { usePage } from '@inertiajs/react';
import { Check, X } from 'lucide-react';

type Pair = { title: string; text: string };
type Full = Card & { content: { for: string[]; gets: string[]; not: string[]; steps: Pair[]; faqs: Pair[] }; duration: string | null; lead: string | null; check: string; checkHref: string | null; partner: string | null };

export default function Service({ service: s, related, choices }: { service: Full; related: Card[]; choices: Choice[] }) {
    const canBook = usePage().props.canBook as boolean;
    return (
        <SiteLayout>
            <Hero title={s.question} text={s.summary} side={
                <Brackets><div className="bg-white p-6 text-ink sm:p-7">
                    <h2 className="text-xl">{s.firstStep}</h2>
                    <p className="mt-3 font-display text-[28px] leading-tight font-semibold text-navy">{s.price ?? 'Fixed price'}</p>
                    <p className="text-muted">{s.price ? 'Excluding VAT' : 'You see it and agree it before we start'}</p>
                    <dl className="mt-5 mb-3 divide-y divide-line border-y border-line empty:hidden">{s.duration && <div className="flex justify-between gap-4 py-3"><dt>Time needed</dt><dd className="font-semibold">{s.duration}</dd></div>}{s.lead && <div className="flex justify-between gap-4 py-3"><dt>Led by</dt><dd className="font-semibold">{s.lead}</dd></div>}</dl><div className="mb-5 border-b border-line pb-3"><Made by={s.delivery} />{s.partner && <p className="mt-1 pl-[30px] font-semibold">{s.partner}</p>}</div>
                    {s.checkHref ? <><ButtonLink href={s.checkHref} className="w-full">Take the free check</ButtonLink><a href="#ask" className="link mt-2 flex min-h-11 items-center justify-center">Or ask a question</a><a href={`${s.checkHref}/sample.pdf`} target="_blank" rel="noopener" className="link flex min-h-11 items-center justify-center">See a sample report (PDF)</a></> : <ButtonLink href="#ask" className="w-full">Ask about this</ButtonLink>}{canBook && <ButtonLink kind="line" href={`/book?service=${s.code}`} className="mt-2 w-full">Book a free call</ButtonLink>}
                </div></Brackets>
            }>{!s.live && <Tag tone="warn">Only staff can see this page</Tag>}</Hero>
            <Wide className="grid gap-x-20 gap-y-12 py-14 sm:py-16 md:grid-cols-2">
                <div><h2 className="text-[26px]">This is for you if</h2><ul className="mt-5 space-y-3">{s.content.for.map((x) => <li key={x} className="flex gap-3 text-lg"><Check size={22} className="mt-1 shrink-0 text-green" aria-hidden />{x}</li>)}</ul></div>
                <div><h2 className="text-[26px]">What you get</h2><ul className="mt-5 space-y-3">{s.content.gets.map((x) => <li key={x} className="flex gap-3 text-lg"><Check size={22} className="mt-1 shrink-0 text-green" aria-hidden />{x}</li>)}</ul></div>
            </Wide>
            <section className="bg-wash py-14 sm:py-16"><Wide>
                <h2 className="text-[26px]">How it works</h2>
                <ol className="mt-7 grid gap-y-7 md:flex">{s.content.steps.map((x) => <li key={x.title} className="border-l-[3px] border-navy pl-5 md:flex-1 md:border-t-[3px] md:border-l-0 md:pt-5 md:pr-7 md:pl-0"><h3 className="text-xl">{x.title}</h3><p className="mt-1">{x.text}</p></li>)}</ol>
                {s.content.not.length > 0 && <div className="mt-10"><h3 className="text-lg">What is not included</h3><ul className="mt-3 flex flex-wrap gap-x-8 gap-y-2">{s.content.not.map((x) => <li key={x} className="flex gap-2"><X size={19} className="mt-0.5 shrink-0 text-muted" aria-hidden />{x}</li>)}</ul></div>}
            </Wide></section>
            <Wide className="py-14"><h2 className="text-[26px]">Common questions</h2><Questions items={s.content.faqs} /></Wide>
            <section id="ask" className="scroll-mt-4 bg-wash py-16"><Wide className="grid gap-x-16 gap-y-8 lg:grid-cols-[340px_1fr]"><Heading title="Ask about this" text="Tell us what is happening. A senior person will read it and reply." /><div className="relative"><EnquiryForm choices={choices} service={s.code} /></div></Wide></section>
            {related.length > 0 && <Wide className="py-14"><h2 className="mb-6 text-[26px]">You may also be asking</h2><ul>{related.map((r) => <ServiceRow key={r.code} s={r} />)}</ul></Wide>}
        </SiteLayout>
    );
}
