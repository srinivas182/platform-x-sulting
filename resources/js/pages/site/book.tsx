import { TimePicker } from '@/components/booking/time-picker';
import { Hero, Wide } from '@/components/site/parts';
import type { Choice } from '@/components/site/types';
import { Area, Button, ButtonLink, cx, Field, Select, Tick } from '@/components/ui';
import SiteLayout from '@/layouts/site';
import { clock, longDay } from '@/lib/times';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Phone, Video } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

type Props = { times: string[]; choices: Choice[]; modes: string[]; languages: string[]; anyone: boolean; picked: { service: string | null; serviceName: string | null; mode: string; language: string }; result: { token: string; check: string; score: number; known: boolean; phone: boolean } | null };

export default function Book({ times, choices, modes, languages, anyone, picked, result }: Props) {
    const pages = (usePage().props.pages ?? []) as string[];
    const [loading, setLoading] = useState(false);
    const f = useForm({ start: '', name: '', email: '', company: '', phone: '', message: '', may_market: false, website: '' });
    const e = f.errors as Record<string, string>;
    const details = useRef<HTMLDivElement>(null);
    const change = (p: Partial<Props['picked']>) => {
        const n = { ...picked, ...p };
        f.setData('start', '');
        router.get('/book', Object.fromEntries(Object.entries({ service: n.service, mode: n.mode, language: n.language, r: result?.token }).filter(([, v]) => v)) as Record<string, string>, { preserveState: true, preserveScroll: true, replace: true, only: ['times', 'picked', 'modes', 'languages'], onStart: () => setLoading(true), onFinish: () => setLoading(false) });
    };
    useEffect(() => { if (e.start) { f.setData('start', ''); router.reload({ only: ['times'] }); } /* Someone took the time, so fetch fresh ones. */ }, [e.start]); // eslint-disable-line
    const pick = (t: string) => { f.setData('start', t); if (t) setTimeout(() => details.current?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }), 60); };
    if (!anyone) return <SiteLayout><Hero title="Our calendar is not open yet" text="Send us a few lines and a senior person will reply with a time."><ButtonLink href="/contact" className="px-7 py-3.5 text-lg">Write to us</ButtonLink></Hero></SiteLayout>;
    return (
        <SiteLayout>
            <Hero title="Talk it through with a senior person" text="Thirty minutes, free. You leave with a clear next step, even if it is not with us." />
            <Wide className="py-10 sm:py-14">
                <div className="mx-auto max-w-3xl space-y-10">
                    {result && <p className="border-l-[6px] border-gold bg-gold-wash px-5 py-4">We will have your {result.check} result ready, so you will not repeat yourself. You scored {result.score} out of 100.</p>}
                    <section aria-labelledby="how"><h2 id="how" className="mb-4 text-2xl">How would you like to talk?</h2>
                        <div className="grid gap-5 sm:grid-cols-2">
                            {!result && <Select label="What is it about?" optional value={picked.service ?? ''} onChange={(x) => change({ service: x.target.value || null })}><option value="">I am not sure yet</option>{choices.map((c) => <option key={c.code} value={c.code}>{c.name}</option>)}</Select>}
                            {languages.length > 1 && <Select label="Language" value={picked.language} onChange={(x) => change({ language: x.target.value })}>{languages.map((l) => <option key={l}>{l}</option>)}</Select>}
                        </div>
                        {modes.length > 1 && <div role="group" aria-label="Way to meet" className="mt-5 grid gap-3 sm:grid-cols-2">{([['video', Video, 'Video call', 'You get a link'], ['phone', Phone, 'Phone call', 'We phone you']] as const).map(([k, I, l, d]) => <button key={k} type="button" aria-pressed={picked.mode === k} onClick={() => change({ mode: k })} className={cx('flex min-h-16 items-center gap-4 rounded-ctl border-[1.5px] px-5 text-left', picked.mode === k ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}><I size={24} aria-hidden /><span><b className="block font-semibold">{l}</b>{d}</span></button>)}</div>}
                    </section>
                    <section aria-labelledby="when" aria-busy={loading} className={cx(loading && 'opacity-50')}><h2 id="when" className="mb-4 text-2xl">When suits you?</h2>{e.start && <p role="alert" className="mb-4 rounded-ctl bg-red-wash p-4 font-medium text-red">{e.start}</p>}<TimePicker times={times} value={f.data.start} onPick={pick} /></section>
                    {f.data.start && (
                        <section aria-labelledby="who" ref={details} className="border-[1.5px] border-navy p-5 sm:p-7">
                            <h2 id="who" className="text-2xl">{longDay(f.data.start)} at {clock(f.data.start)}</h2>
                            <p className="mt-1 mb-6 text-muted">{picked.mode === 'video' ? 'Video call' : 'Phone call'}, 30 minutes, {picked.language}</p>
                            <form className="relative grid gap-5 sm:grid-cols-2" onSubmit={(x) => { x.preventDefault(); f.transform((d) => ({ ...d, mode: picked.mode, language: picked.language, service: picked.service, r: result?.token })); f.post('/book', { preserveScroll: true }); }}>
                                {result?.known ? <p className="sm:col-span-2">We will use the name and email you gave us for your report.</p> : <>
                                    <Field label="Your name" required autoComplete="name" value={f.data.name} onChange={(x) => f.setData('name', x.target.value)} error={e.name} />
                                    <Field label="Email" type="email" required autoComplete="email" value={f.data.email} onChange={(x) => f.setData('email', x.target.value)} error={e.email} />
                                    <Field label="Company" optional autoComplete="organization" value={f.data.company} onChange={(x) => f.setData('company', x.target.value)} error={e.company} />
                                </>}
                                {!result?.phone && <Field label="Phone" type="tel" autoComplete="tel" optional={picked.mode !== 'phone'} required={picked.mode === 'phone'} value={f.data.phone} onChange={(x) => f.setData('phone', x.target.value)} error={e.phone} />}
                                <div className="sm:col-span-2"><Area label="Anything we should know first?" optional rows={3} value={f.data.message} onChange={(x) => f.setData('message', x.target.value)} error={e.message} /></div>
                                <div className="absolute -left-[9999px]" aria-hidden><label>Leave this empty<input tabIndex={-1} autoComplete="off" value={f.data.website} onChange={(x) => f.setData('website', x.target.value)} /></label></div>
                                <div className="sm:col-span-2">{!result?.known && <Tick checked={f.data.may_market} onChange={(x) => f.setData('may_market', x.target.checked)}>Send me useful tips and news by email. I can stop at any time.</Tick>}<Button type="submit" busy={f.processing} className="mt-3 w-full sm:w-auto">Book this call</Button><p className="mt-3 text-sm text-muted">You can move or cancel it yourself. {pages.includes('privacy') && <Link href="/privacy" className="link">How we handle your information</Link>}</p></div>
                            </form>
                        </section>
                    )}
                </div>
            </Wide>
        </SiteLayout>
    );
}
