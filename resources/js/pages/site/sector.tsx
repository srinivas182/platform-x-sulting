import { ArticleRow, EnquiryForm, Heading, Hero, ServiceRow, Wide } from '@/components/site/parts';
import { type Article, type Card, type Choice, madeBy } from '@/components/site/types';
import { ButtonLink } from '@/components/ui';
import SiteLayout from '@/layouts/site';
import { Link } from '@inertiajs/react';

type Props = { sector: { name: string; slug: string; summary: string; signs: string[]; asks: string[]; stages: { title: string; text: string; services: Card[] }[] }; services: Card[]; articles: Article[]; choices: Choice[] };

export default function Sector({ sector: s, services, articles, choices }: Props) {
    const proof = articles.filter((a) => ['case_study', 'project'].includes(a.kindId));
    const reading = articles.filter((a) => !proof.includes(a));
    return (
        <SiteLayout>
            <Hero title={s.name} text={s.summary}><ButtonLink href="#ask" className="px-7 py-3.5 text-lg">Talk to us</ButtonLink></Hero>
            <Wide className="grid gap-x-16 gap-y-7 py-14 sm:py-16 lg:grid-cols-[340px_1fr]"><Heading title="Do any of these sound familiar?" /><ul className="grid gap-x-10 sm:grid-cols-2">{s.signs.map((x) => <li key={x} className="border-t-[3px] border-navy py-5 font-display text-lg font-semibold text-navy">{x}</li>)}</ul></Wide>
            {s.stages.length > 0 && (
                <section className="bg-wash py-14 sm:py-20"><Wide><Heading title="Help at every stage" text="Start where you are now." />
                    <ol className="mt-10 grid gap-x-7 gap-y-9 sm:grid-cols-2 lg:grid-cols-4">{s.stages.map((g) => <li key={g.title} className="border-t-[3px] border-navy pt-5 lg:row-span-3 lg:grid lg:grid-rows-subgrid lg:gap-y-0"><h3 className="text-xl">{g.title}</h3><p className="mt-2 mb-4">{g.text}</p><ul>{g.services.map((c) => <li key={c.code} className="border-t border-[#c8d2e0] py-3"><Link href={c.href} className="link">{c.firstStep}</Link><p className="mt-0.5 text-sm text-muted">{madeBy[c.delivery]}</p></li>)}</ul></li>)}</ol>
                </Wide></section>
            )}
            {s.asks.length > 0 && <section className="on-dark bg-navy py-14 text-white sm:py-16"><Wide className="grid gap-x-16 gap-y-8 lg:grid-cols-[340px_1fr]"><div><h2 className="text-[28px] leading-tight text-white sm:text-4xl">Take these to your next site meeting</h2><p className="mt-3 text-lg text-[#c9d4e6]">If nobody can answer one of them, start there.</p></div><ul>{s.asks.map((x) => <li key={x} className="border-t border-navy-3 py-4 text-xl">{x}</li>)}</ul></Wide></section>}
            {services.length > 0 && <Wide className="py-14 sm:py-16"><Heading title="Where most people start" /><ul className="mt-8">{services.map((c) => <ServiceRow key={c.code} s={c} />)}</ul></Wide>}
            {proof.length > 0 && <Wide className="pb-14"><Heading title="Projects and results" text="Shared with each client’s written approval." /><ul className="mt-8">{proof.map((a) => <ArticleRow key={a.href} a={a} />)}</ul></Wide>}
            {reading.length > 0 && <Wide className="pb-14"><Heading title="Worth your time" /><ul className="mt-8">{reading.map((a) => <ArticleRow key={a.href} a={a} />)}</ul></Wide>}
            <section id="ask" className="scroll-mt-4 bg-wash py-16"><Wide className="grid gap-x-16 gap-y-8 lg:grid-cols-[340px_1fr]"><Heading title="Tell us what is happening" text="A senior person will read it and reply." /><div className="relative"><EnquiryForm choices={choices} sector={s.slug} /></div></Wide></section>
        </SiteLayout>
    );
}
