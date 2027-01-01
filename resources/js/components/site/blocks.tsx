import { ButtonLink, cx } from '@/components/ui';
import { Link } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { ArticleRow, CheckList, EnquiryForm, Heading, Hero, MarginTool, Offer, Wide } from './parts';
import { type Block, type SiteData, tint } from './types';

const sample = [['Price', 35], ['Risk', 50], ['Value', 60], ['Cost', 45], ['Scale', 55]] as const;
const five = ['var(--color-b-blue)', 'var(--color-b-red)', 'var(--color-b-green)', 'var(--color-b-gold)', 'var(--color-b-indigo)', 'var(--color-navy)'];

/** True when a self-filling block has something to show. Visitors never see an empty section. */
function has(b: Block, d: SiteData) {
    return ({ problems: d.problems, firststeps: d.problems, sectors: d.sectors, partners: d.partners, library: d.library, checks: d.checks } as Record<string, unknown[]>)[b.type]?.length !== 0;
}

export function Blocks({ blocks, data, editing }: { blocks: Block[]; data: SiteData; editing?: boolean }) {
    return <>{blocks.map((b, n) => {
        if (!has(b, data)) return editing ? <Empty key={b.id} type={b.type} /> : null;
        return <One key={b.id} b={b} d={data} first={n === 0} />;
    })}</>;
}

const Empty = ({ type }: { type: string }) => <div className="border-y border-dashed border-field bg-wash px-4 py-8 text-center text-muted">{({ partners: 'Partners will show here once one is signed and agrees to be named.', checks: 'Checks will show here once their scoring is approved and their service is live.', library: 'The newest published items will show here.' } as Record<string, string>)[type] ?? 'This fills itself when something is live.'}</div>;

function One({ b, d, first }: { b: Block; d: SiteData; first: boolean }) {
    const items = b.items ?? [];
    const button = b.button && b.link ? b.button : null;
    switch (b.type) {
        case 'hero':
            return <Hero title={b.title} text={b.text} side={b.tool === 'margin' ? <MarginTool /> : undefined}>{button && <><ButtonLink href={b.link!} className="px-7 py-3.5 text-lg">{button}</ButtonLink>{b.note && <p className="mt-4 text-[#a9b7cd]">{b.note}</p>}</>}{!button && b.note && <p className="text-[#a9b7cd]">{b.note}</p>}</Hero>;
        case 'problems':
            return <section className="py-16 sm:py-20"><Wide><Heading title={b.title} text={b.text} /><div className="mt-10 grid gap-x-5 gap-y-10 sm:grid-cols-2 lg:grid-cols-5">{d.problems.map((p) => <div key={p.id} className="border-t-[7px] pt-5 lg:row-span-3 lg:grid lg:grid-rows-subgrid lg:gap-y-0" style={{ borderColor: tint[p.id] }}><h3 className="text-lg">{p.label}</h3><p className="mt-2">{p.question}</p><ul className="mt-3">{p.services.map((s) => <li key={s.code}><Link href={s.href} className="flex min-h-11 items-center border-t border-line py-2 text-[15px] hover:text-blue hover:underline">{s.name}</Link></li>)}</ul></div>)}</div></Wide></section>;
        case 'sample':
            return (
                <section className="bg-wash py-16 sm:py-20"><Wide className="grid items-center gap-12 lg:grid-cols-[1fr_540px] lg:gap-20">
                    <div><Heading title={b.title} text={b.text} /><ul className="mt-7 space-y-3.5">{items.map((i) => <li key={i.title} className="flex gap-3 text-lg"><Check size={23} className="mt-0.5 shrink-0 text-green" aria-hidden />{i.title}</li>)}</ul></div>
                    <figure className="border-[1.5px] border-navy bg-white p-6 sm:p-8"><div className="grid items-center gap-6 sm:grid-cols-[140px_1fr]">
                        <svg viewBox="0 0 120 120" className="mx-auto size-36" role="img" aria-label="Score 49 out of 100"><circle cx="60" cy="60" r="50" fill="none" stroke="#e6ebf3" strokeWidth="12" /><circle cx="60" cy="60" r="50" fill="none" stroke="#f5a800" strokeWidth="12" strokeDasharray="153.9 400" transform="rotate(-90 60 60)" strokeLinecap="round" /><text x="60" y="68" textAnchor="middle" fontFamily="Poppins" fontWeight="600" fontSize="35" fill="#0c172b">49</text><text x="60" y="84" textAnchor="middle" fontSize="10.5" fill="#52607a">out of 100</text></svg>
                        <dl className="space-y-2.5">{sample.map(([l, v]) => <div key={l} className="grid grid-cols-[48px_1fr_26px] items-center gap-3"><dt>{l}</dt><dd className="contents"><span className="h-2.5 overflow-hidden rounded-full bg-[#e6ebf3]"><span className={cx('block h-full', v === 35 ? 'bg-b-red' : 'bg-b-blue')} style={{ width: `${v}%` }} /></span><b className="text-right">{v}</b></dd></div>)}</dl>
                    </div><figcaption className="mt-6 border-t border-line pt-4 text-sm text-muted">A sample result for an invented company.</figcaption></figure>
                </Wide></section>
            );
        case 'checks':
            return <section className="py-16 sm:py-20"><Wide><Heading title={b.title} text={b.text} /><CheckList checks={d.checks} /></Wide></section>;
        case 'steps':
            return <section className="py-16 sm:py-20"><Wide><Heading title={b.title} text={b.text} /><ol className="mt-10 grid gap-y-8 lg:flex">{items.map((i, n) => <li key={i.title} className="relative border-l-[3px] border-navy pl-6 lg:flex-1 lg:border-t-[3px] lg:border-l-0 lg:pt-5 lg:pr-6 lg:pl-0"><span className="absolute top-1 -left-[10px] size-[17px] rounded-[3px] lg:-top-[10px] lg:left-0" style={{ background: five[n] }} aria-hidden /><h3 className="text-xl">{i.title}</h3>{i.text && <p className="mt-1.5">{i.text}</p>}</li>)}</ol></Wide></section>;
        case 'points':
            return <section className="py-14 sm:py-16"><Wide className="grid gap-x-16 gap-y-8 lg:grid-cols-[340px_1fr]"><Heading title={b.title} text={b.text} /><ul className="grid gap-x-10 sm:grid-cols-2">{items.map((i) => <li key={i.title} className="border-t border-line py-5"><h3 className="text-lg">{i.title}</h3>{i.text && <p className="mt-1">{i.text}</p>}</li>)}</ul></Wide></section>;
        case 'words': {
            const As = first ? 'h1' : 'h2';
            return <section className="py-14 sm:py-16"><Wide><div className="max-w-[68ch]"><As className="text-3xl tracking-tight sm:text-4xl">{b.title}</As>{(b.text ?? '').split(/\n\s*\n/).map((p, n) => <p key={n} className="mt-5 text-lg whitespace-pre-line">{p}</p>)}</div></Wide></section>;
        }
        case 'firststeps': {
            const all = d.problems.flatMap((p) => p.services).slice(0, 2);
            return <section className="py-14 sm:py-16"><Wide><Heading title={b.title} text={b.text} /><div className="mt-8 grid divide-y-[1.5px] divide-navy border-[1.5px] border-navy md:grid-cols-2 md:divide-x-[1.5px] md:divide-y-0">{all.map((s) => <Offer key={s.code} s={s} />)}</div></Wide></section>;
        }
        case 'sectors':
            return <section className="bg-wash py-16 sm:py-20"><Wide><Heading title={b.title} text={b.text} /><ul className="mt-9 grid gap-x-10 sm:grid-cols-2 lg:grid-cols-3">{d.sectors.map((s) => <li key={s.href}><Link href={s.href} className="flex min-h-15 items-center border-t border-[#c8d2e0] py-3 font-display font-semibold text-navy hover:underline">{s.name}</Link></li>)}</ul></Wide></section>;
        case 'partners':
            return <section className="py-14 sm:py-16"><Wide><Heading title={b.title} text={b.text} /><ul className="mt-8">{d.partners.map((p) => <li key={p.name} className="grid gap-x-10 gap-y-1 border-t border-line py-6 md:grid-cols-[300px_1fr]"><div><h3 className="text-xl">{p.name}</h3><p className="text-muted">{p.field}</p></div><div><p>{p.summary}</p>{p.website && <a href={p.website} rel="noopener" className="link mt-2 inline-block">Visit their website</a>}</div></li>)}</ul></Wide></section>;
        case 'library':
            return <section className="py-14 sm:py-16"><Wide><div className="flex flex-wrap items-end justify-between gap-4"><Heading title={b.title} text={b.text} /><Link href="/insights" className="link">See everything</Link></div><ul className="mt-8">{d.library.map((a) => <ArticleRow key={a.href} a={a} />)}</ul></Wide></section>;
        case 'questions':
            return <section className="py-14 sm:py-16"><Wide><Heading title={b.title} /><Questions items={items} /></Wide></section>;
        case 'enquiry':
            return <section className="bg-wash py-16"><Wide className="grid gap-x-16 gap-y-8 lg:grid-cols-[340px_1fr]"><Heading title={b.title} text={b.text} /><div className="relative"><EnquiryForm choices={[]} /></div></Wide></section>;
        case 'action':
            return <section className="on-dark border-b border-navy-3 bg-navy py-16 text-white"><Wide className="flex flex-wrap items-center justify-between gap-8"><h2 className="max-w-2xl text-[28px] leading-tight text-white sm:text-4xl">{b.title}</h2>{button && <ButtonLink href={b.link!} className="px-7 py-3.5 text-lg">{button}</ButtonLink>}</Wide></section>;
    }
    return null;
}

export function Questions({ items }: { items: { title: string; text: string }[] }) {
    return <div className="mt-6 max-w-4xl border-b border-line">{items.map((i) => <details key={i.title} className="group border-t border-line"><summary className="flex min-h-15 list-none items-center justify-between gap-6 py-4 text-lg font-semibold [&::-webkit-details-marker]:hidden">{i.title}<span className="text-2xl leading-none font-normal text-blue group-open:rotate-45" aria-hidden>+</span></summary><p className="max-w-3xl pb-6">{i.text}</p></details>)}</div>;
}
