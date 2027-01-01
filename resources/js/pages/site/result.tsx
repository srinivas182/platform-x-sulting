import type { Result } from '@/components/checks/logic';
import { Findings, ScoreCard } from '@/components/checks/result-view';
import { Offer, Wide } from '@/components/site/parts';
import type { Card } from '@/components/site/types';
import { Brackets, Button, ButtonLink, Field, Tick } from '@/components/ui';
import SiteLayout from '@/layouts/site';
import { Link, useForm, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';

type Props = { result: Result; token: string; claimed: boolean; emailed: boolean; check: { name: string; url: string; question: string }; service: Card | null };

export default function ResultPage({ result: r, token, claimed, emailed, check, service }: Props) {
    return (
        <SiteLayout>
            <section className="on-dark bg-navy pt-8 pb-14 text-white sm:pt-12"><Wide className="grid items-center gap-10 lg:grid-cols-[1fr_620px]"><div><p className="text-[#a9b7cd]">{check.name}</p><h1 className="mt-1 text-[32px] leading-tight text-white sm:text-5xl">Here is your result</h1><p className="mt-4 text-lg text-[#c9d4e6]">{r.band.text}</p></div><Brackets><div className="bg-white p-5 text-ink sm:p-7"><ScoreCard r={r} /></div></Brackets></Wide></section>
            <Wide className="grid items-start gap-x-16 gap-y-12 py-12 sm:py-16 lg:grid-cols-[1fr_420px]">
                <div className="space-y-12"><Findings r={r} /><Invite check={check} /></div>
                <div className="lg:sticky lg:top-6"><Claim token={token} claimed={claimed} emailed={emailed} name={check.name} /></div>
            </Wide>
            {service && <section className="bg-wash py-14"><Wide><h2 className="mb-6 text-[26px] sm:text-3xl">If you want help with this</h2><div className="max-w-2xl border-[1.5px] border-navy bg-white"><Offer s={service} /></div></Wide></section>}
        </SiteLayout>
    );
}

function Claim({ token, claimed, emailed, name }: { token: string; claimed: boolean; emailed: boolean; name: string }) {
    const pages = (usePage().props.pages ?? []) as string[];
    const canBook = usePage().props.canBook as boolean;
    const f = useForm({ name: '', email: '', company: '', phone: '', call: false, may_market: false, may_whatsapp: false, website: '' });
    if (claimed) return <div role="status" className="border-[1.5px] border-navy p-6"><h2 className="text-xl">Your report is ready</h2><p className="mt-2 mb-5">{emailed ? 'We are also emailing you a copy.' : 'Keep a copy for your next meeting.'}</p><a className="btn btn-main w-full" href={`/results/${token}/report.pdf`}><Download size={19} aria-hidden />Download the PDF<span className="sr-only"> of your {name}</span></a>{canBook && <div className="mt-6 border-t border-line pt-5"><h3 className="text-base">Want someone to talk you through it?</h3><p className="mt-1 mb-4 text-muted">A free 30-minute call. We will have your result ready.</p><ButtonLink kind="line" href={`/book?r=${token}`} className="w-full">Choose a time</ButtonLink></div>}</div>;
    return (
        <form className="relative space-y-5 border-[1.5px] border-navy p-5 sm:p-6" onSubmit={(e) => { e.preventDefault(); f.post(`/results/${token}`, { preserveScroll: true }); }}>
            <div><h2 className="text-xl">Keep this as a report</h2><p className="mt-1 text-muted">A PDF with your score, your first step and your answers.</p></div>
            <Field label="Your name" required autoComplete="name" value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} error={f.errors.name} />
            <Field label="Email" type="email" required autoComplete="email" value={f.data.email} onChange={(e) => f.setData('email', e.target.value)} error={f.errors.email} />
            <Field label="Company" optional autoComplete="organization" value={f.data.company} onChange={(e) => f.setData('company', e.target.value)} error={f.errors.company} />
            <div><Tick checked={f.data.call} onChange={(e) => f.setData('call', e.target.checked)}>I would like someone to talk me through it</Tick><Tick checked={f.data.may_market} onChange={(e) => f.setData('may_market', e.target.checked)}>Send me useful tips and news by email. I can stop at any time.</Tick>{f.data.phone.trim() && <Tick checked={f.data.may_whatsapp} onChange={(e) => f.setData('may_whatsapp', e.target.checked)}>You may also send me tips and news on WhatsApp. I can stop at any time.</Tick>}</div>
            {f.data.call && <Field label="Phone" optional type="tel" autoComplete="tel" value={f.data.phone} onChange={(e) => f.setData('phone', e.target.value)} error={f.errors.phone} />}
            <div className="absolute -left-[9999px]" aria-hidden><label>Leave this empty<input tabIndex={-1} autoComplete="off" value={f.data.website} onChange={(e) => f.setData('website', e.target.value)} /></label></div>
            <Button type="submit" busy={f.processing} className="w-full">Get my report</Button>
            <p className="text-sm text-muted">Our team will see your result with your name. {pages.includes('privacy') && <Link href="/privacy" className="link">How we handle your information</Link>}</p>
        </form>
    );
}

/** Shares the check itself, never the person's score. */
function Invite({ check }: { check: Props['check'] }) {
    const [done, setDone] = useState('');
    const text = `${check.question} This free check takes a few minutes: ${check.url}`;
    const share = async () => {
        if (navigator.share) { try { await navigator.share({ text: check.question, url: check.url }); } catch { /* closed by the person */ } return; }
        try { await navigator.clipboard.writeText(check.url); setDone('Link copied'); } catch { setDone(check.url); }
    };
    return <section className="border-t border-line pt-8"><h2 className="text-xl">Know someone who should try this?</h2><p className="mt-1 mb-4 text-muted">They get the questions. Your answers and score stay private.</p><div className="flex flex-wrap items-center gap-3"><a className="btn btn-line" href={`https://wa.me/?text=${encodeURIComponent(text)}`} target="_blank" rel="noopener">Send on WhatsApp</a><Button kind="line" onClick={share}>Share or copy the link</Button><span role="status" className="font-medium text-green">{done}</span></div></section>;
}
