import { Button, Brackets, ButtonLink, Area, cx, Field, Select, Tag, Tick } from '@/components/ui';
import { million, priceEffect, salesStops } from '@/lib/margin';
import { day } from '@/lib/shared';
import { Link, useForm, usePage } from '@inertiajs/react';
import { Check, ChevronRight } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { type Article, type Card, type CheckCard, type Choice, madeBy, tint } from './types';

export const Wide = ({ children, className }: { children: ReactNode; className?: string }) => <div className={cx('mx-auto max-w-6xl px-4 sm:px-6', className)}>{children}</div>;

export function Heading({ title, text, as: As = 'h2' }: { title: string; text?: string; as?: 'h1' | 'h2' }) {
    return <div className="max-w-3xl"><As className="text-[28px] leading-tight tracking-tight sm:text-4xl">{title}</As>{text && <p className="mt-3 text-lg text-muted">{text}</p>}</div>;
}

export function Hero({ title, text, children, side }: { title: string; text?: string; children?: ReactNode; side?: ReactNode }) {
    return (
        <section className="on-dark bg-navy pt-10 pb-16 text-white sm:pt-14 sm:pb-20">
            <Wide className={side ? 'grid items-center gap-12 lg:grid-cols-[1fr_500px] lg:gap-16' : ''}>
                <div className="max-w-3xl">
                    <h1 className={cx('leading-[1.08] tracking-tight text-white', side ? 'text-[38px] sm:text-6xl' : 'text-[36px] sm:text-[54px]')}>{title}</h1>
                    {text && <p className="mt-5 max-w-2xl text-lg text-[#c9d4e6] sm:text-xl">{text}</p>}
                    {children && <div className="mt-8">{children}</div>}
                </div>
                {side}
            </Wide>
        </section>
    );
}

/** A real calculator. Nothing typed here leaves the page. */
export function MarginTool() {
    const [at, setAt] = useState(salesStops.indexOf(20_000_000));
    const [margin, setMargin] = useState(8);
    const sales = salesStops[at];
    const { profit, gain, rise } = priceEffect(sales, margin, 1);
    return (
        <Brackets>
            <div className="bg-white p-5 text-ink sm:p-7">
                <h2 className="text-xl sm:text-[22px]">What would 1% on price do?</h2>
                <label htmlFor="sales" className="mt-5 flex items-baseline justify-between gap-3">Yearly sales <b className="font-display text-lg text-navy">{million(sales)}</b></label>
                <input id="sales" type="range" min={0} max={salesStops.length - 1} value={at} onChange={(e) => setAt(Number(e.target.value))} aria-valuetext={million(sales)} className="h-9 w-full accent-blue" />
                <label htmlFor="margin" className="mt-2 flex items-baseline justify-between gap-3">Operating profit <b className="font-display text-lg text-navy">{margin}% of sales</b></label>
                <input id="margin" type="range" min={1} max={30} value={margin} onChange={(e) => setMargin(Number(e.target.value))} aria-valuetext={`${margin}%`} className="h-9 w-full accent-blue" />
                <div className="mt-4 border-t border-line pt-5" aria-live="polite">
                    <p>1% more on price could add</p>
                    <p className="font-display text-[34px] leading-tight font-semibold text-navy sm:text-[40px]">{million(gain)}</p>
                    <div className="mt-4 space-y-1.5" aria-hidden>
                        <div className="h-4 bg-navy" style={{ width: `${(profit / (profit + gain)) * 100}%` }} />
                        <div className="flex h-4"><span className="bg-navy" style={{ width: `${(profit / (profit + gain)) * 100}%` }} /><span className="flex-1 bg-b-green" /></div>
                    </div>
                    <p className="mt-3">Your profit would go from {million(profit)} to <b>{million(profit + gain)}</b> a year, up <b>{rise.toFixed(1).replace(/\.0$/, '')}%</b>.</p>
                    <p className="mt-2 text-sm text-muted">If you sell the same amount. An estimate, not a promise.</p>
                </div>
            </div>
        </Brackets>
    );
}

export function ServiceRow({ s }: { s: Card }) {
    return (
        <li>
            <Link href={s.href} className="group flex flex-wrap items-baseline gap-x-8 gap-y-1 border-t border-line py-5">
                <span className="flex-1 basis-72"><span className="font-display text-lg font-semibold text-navy group-hover:underline">{s.question}</span><span className="mt-0.5 block text-muted">{s.name}</span></span>
                <span className="basis-64"><b className="font-semibold">{s.firstStep}</b><span className="block text-sm text-muted">{s.price ?? 'Fixed price, agreed before we start'}</span></span>
                {!s.live && <Tag tone="warn">Not live</Tag>}
            </Link>
        </li>
    );
}

export function Offer({ s }: { s: Card }) {
    return (
        <div className="flex flex-col p-6 sm:p-8">
            <h3 className="text-xl sm:text-2xl">{s.firstStep}</h3>
            <p className="mt-2 mb-6">{s.summary}</p>
            <div className="mt-auto flex flex-wrap items-center justify-between gap-4"><b className="font-display text-lg font-semibold text-navy">{s.price ?? 'Fixed price, agreed first'}</b><ButtonLink href={s.href} kind="line">See what you get</ButtonLink></div>
        </div>
    );
}

export function ArticleRow({ a }: { a: Article }) {
    return (
        <li>
            <Link href={a.href} className="group grid gap-x-10 gap-y-1 border-t border-line py-6 md:grid-cols-[150px_1fr]">
                <span className="text-sm text-muted"><b className="block font-semibold text-blue">{a.kind}</b>{a.date ? day(a.date) : 'Draft'}</span>
                <span><span className="font-display text-xl font-semibold text-navy group-hover:underline">{a.title}</span><span className="mt-1 block max-w-3xl">{a.summary}</span><span className="mt-2 block text-sm text-muted">{a.author && `${a.author}, `}{a.minutes} minute read{a.sector && `, ${a.sector}`}</span></span>
            </Link>
        </li>
    );
}

export function CheckList({ checks }: { checks: CheckCard[] }) {
    return <ul className="mt-9 border-b border-line">{checks.map((c) => <li key={c.href}><Link href={c.href} className="group flex items-center gap-x-4 border-t border-line py-4 sm:gap-x-8 sm:py-6"><span className="h-12 w-2 shrink-0" style={{ background: tint[c.problem] }} aria-hidden /><span className="min-w-0 flex-1"><span className="block font-display text-xl font-semibold text-navy group-hover:underline">{c.question}</span><span className="text-muted">{c.name}, about {Math.max(3, Math.round(c.count / 3.5))} minutes</span></span><ChevronRight size={22} className="shrink-0 text-muted sm:hidden" aria-hidden /><span className="btn btn-line hidden sm:inline-flex">Start<span className="sr-only"> the {c.name}</span></span></Link></li>)}</ul>;
}

export const Made = ({ by }: { by: Card['delivery'] }) => <p className="flex gap-2.5"><Check size={20} className="mt-0.5 shrink-0 text-green" aria-hidden />{madeBy[by]}</p>;

export function EnquiryForm({ choices, service, sector }: { choices: Choice[]; service?: string; sector?: string }) {
    const f = useForm({ name: '', email: '', phone: '', company: '', message: '', service: service ?? '', sector: sector ?? '', may_market: false, may_whatsapp: false, page: '', website: '' });
    const pages = (usePage().props.pages ?? []) as string[];
    const [sent, setSent] = useState(false);
    if (sent) return <div role="status" className="rounded-box bg-green-wash p-7"><h3 className="text-xl">We have your message</h3><p className="mt-2">A person will read it and reply to {f.data.email || 'you'}. If it is urgent, say so in a reply to our email.</p></div>;
    return (
        <form className="grid gap-5 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); f.transform((d) => ({ ...d, page: window.location.pathname })); f.post('/enquiry', { preserveScroll: true, onSuccess: () => setSent(true) }); }}>
            <Field label="Your name" required autoComplete="name" value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} error={f.errors.name} />
            <Field label="Email" type="email" required autoComplete="email" value={f.data.email} onChange={(e) => f.setData('email', e.target.value)} error={f.errors.email} />
            <Field label="Company" optional autoComplete="organization" value={f.data.company} onChange={(e) => f.setData('company', e.target.value)} error={f.errors.company} />
            <Field label="Phone" optional type="tel" autoComplete="tel" value={f.data.phone} onChange={(e) => f.setData('phone', e.target.value)} error={f.errors.phone} />
            {!service && choices.length > 0 && <div className="sm:col-span-2"><Select label="What is it about?" optional value={f.data.service} onChange={(e) => f.setData('service', e.target.value)}><option value="">I am not sure yet</option>{choices.map((c) => <option key={c.code} value={c.code}>{c.name}</option>)}</Select></div>}
            <div className="sm:col-span-2"><Area label="What is worrying you?" required rows={5} value={f.data.message} onChange={(e) => f.setData('message', e.target.value)} error={f.errors.message} /></div>
            <div className="absolute -left-[9999px]" aria-hidden><label>Leave this empty<input tabIndex={-1} autoComplete="off" value={f.data.website} onChange={(e) => f.setData('website', e.target.value)} /></label></div>
            <div className="sm:col-span-2"><Tick checked={f.data.may_market} onChange={(e) => f.setData('may_market', e.target.checked)}>Send me useful tips and news by email. I can stop at any time.</Tick>{f.data.phone.trim() && <Tick checked={f.data.may_whatsapp} onChange={(e) => f.setData('may_whatsapp', e.target.checked)}>You may also send me tips and news on WhatsApp. I can stop at any time.</Tick>}<p className="mt-1 mb-4 text-sm text-muted">We use your details to reply to you, and send tips only if you tick the box. {pages.includes('privacy') && <Link href="/privacy" className="link">How we handle your information</Link>}</p><Button type="submit" busy={f.processing} className="w-full sm:w-auto">Send my message</Button></div>
        </form>
    );
}
