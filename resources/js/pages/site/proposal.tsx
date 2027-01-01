import { Area, Brackets, Button, ButtonLink, cx, Dialog, Field, Tick } from '@/components/ui';
import SiteLayout from '@/layouts/site';
import { type Content, type Sums, whenText } from '@/lib/proposal';
import { day, dayTime, money } from '@/lib/shared';
import { router, useForm } from '@inertiajs/react';
import { Check, Download } from 'lucide-react';
import { type ReactNode, useState } from 'react';

type Full = { content: Content; terms: string; discount: number; vatRate: number; hash: string; sums: Sums; until: string | null; from: { name: string; job: string | null }; signature: { name: string; role: string; at: string } | null };
type Props = { proposal: { token: string; reference: string; status: 'sent' | 'accepted' | 'declined' | 'expired' | 'changing'; title: string; for: string } & Partial<Full>; comments: { id: number; mine: boolean; name: string; body: string; when: string }[]; invoice: string | null };

export default function ClientProposal({ proposal: p, comments, invoice }: Props) {
    const [no, setNo] = useState(false);
    const c = p.content;
    return (
        <SiteLayout quiet>
            <section className="on-dark bg-navy text-white"><div className="mx-auto max-w-4xl px-4 py-10 sm:px-6 sm:py-16"><h1 className="text-3xl text-white sm:text-5xl">{p.title}</h1><p className="mt-4 text-lg text-[#c9d4e6]">For {p.for}{p.from && `, from ${p.from.name}${p.from.job ? `, ${p.from.job}` : ''}`}</p>
                {p.status === 'sent' && <div className="mt-7 flex flex-wrap items-center gap-4"><a href="#accept" className="btn btn-clear">Go to price and signature</a>{p.until && <span className="text-[#c9d4e6]">Open until {day(p.until)}</span>}</div>}
                {p.status === 'accepted' && <p className="mt-6 flex items-start gap-3 text-lg"><Check className="mt-1 shrink-0 text-gold" aria-hidden />Signed by {p.signature?.name} on {dayTime(p.signature!.at)}</p>}</div></section>
            <div className="mx-auto max-w-4xl space-y-10 px-4 py-10 sm:px-6 sm:py-14">
                {p.status === 'changing' && <Box title="We are updating this proposal">A new version is on its way. You will get an email, and this link will keep working.</Box>}
                {p.status === 'expired' && <Box title="This proposal has closed">The time to accept it has passed. Ask us below and we will send you a fresh one.</Box>}
                {p.status === 'declined' && <Box title="You said no to this proposal">Thank you for telling us. If something changes, write to us below.</Box>}
                {p.status === 'accepted' && <Box title="What happens now"><p>We have emailed your signed copy. We will be in touch about the first step.</p><div className="mt-5 flex flex-wrap gap-3">{invoice && <ButtonLink href={`/invoices/${invoice}`}>See your invoice</ButtonLink>}<a className="btn btn-line" href={`/proposals/${p.token}/copy.pdf`}><Download size={19} aria-hidden />Download the signed copy</a></div></Box>}
                {c && p.sums && <>
                    <p className="text-xl leading-relaxed whitespace-pre-line">{c.summary}</p>
                    <Part title="What you get"><ul className="space-y-3">{c.scope.map((x) => <li key={x} className="flex gap-3 text-lg"><Check size={22} className="mt-1 shrink-0 text-green" aria-hidden />{x}</li>)}</ul></Part>
                    {c.timeline.length > 0 && <Part title="How it will go"><ol className="space-y-5">{c.timeline.map((t) => <li key={t.title} className="border-l-4 border-navy pl-5"><h3 className="text-lg">{t.title}</h3><p>{t.text}</p></li>)}</ol></Part>}
                    {(c.exclusions.length > 0 || c.assumptions.length > 0) && <div className="grid gap-8 border-t border-line pt-8 sm:grid-cols-2">{([['What is not included', c.exclusions], ['What we are assuming', c.assumptions]] as [string, string[]][]).map(([t, x]) => x.length > 0 && <section key={t}><h2 className="text-xl">{t}</h2><ul className="mt-3 list-disc space-y-2 pl-5">{x.map((y) => <li key={y}>{y}</li>)}</ul></section>)}</div>}
                    <div id="accept" className="scroll-mt-6"><Brackets><section className="bg-white p-5 sm:p-9"><h2 className="text-2xl">Price</h2>
                        <ul className="mt-4 divide-y divide-line border-y border-line">{c.lines.map((l, n) => <li key={n} className="flex justify-between gap-5 py-3 text-lg"><span>{l.text}{l.qty > 1 && <span className="block text-base text-muted">{l.qty} × {money(l.each)}</span>}</span><b className="whitespace-nowrap">{money(l.qty * l.each)}</b></li>)}</ul>
                        <dl className="mt-4 space-y-1.5">{p.sums.discount > 0 && <Row l={`Discount, ${p.discount}%`} v={`-${money(p.sums.discount)}`} />}{(p.vatRate ?? 0) > 0 && <><Row l="Excluding VAT" v={money(p.sums.subtotal - p.sums.discount)} /><Row l={`VAT, ${p.vatRate}%`} v={money(p.sums.vat)} /></>}<div className="flex items-baseline justify-between gap-4 border-t-2 border-navy pt-3"><dt className="text-lg font-semibold">Total{(p.vatRate ?? 0) <= 0 && <span className="block text-sm font-normal text-muted">No VAT is charged</span>}</dt><dd className="font-display text-3xl font-semibold text-navy">{money(p.sums.total)}</dd></div></dl>
                        <h3 className="mt-7 text-lg">When you pay</h3><ul className="mt-2 divide-y divide-line">{c.stages.map((s, n) => <li key={n} className="flex justify-between gap-5 py-2.5"><span>{s.label}<span className="block text-sm text-muted">{whenText(s, day)}</span></span><b className="whitespace-nowrap">{s.percent}%</b></li>)}</ul>
                        <details className="mt-6 border-y border-line py-3" open={p.status === 'sent'}><summary className="min-h-11 cursor-pointer text-lg font-semibold text-navy">Terms</summary><p className="mt-2 whitespace-pre-line">{p.terms}</p></details>
                        {p.status === 'sent' && <Accept p={p} no={() => setNo(true)} />}
                    </section></Brackets></div>
                    {p.status !== 'accepted' && <p><a className="link inline-flex min-h-11 items-center gap-2" href={`/proposals/${p.token}/copy.pdf`}><Download size={18} aria-hidden />Download as a PDF</a></p>}
                </>}
                <Talk token={p.token} comments={comments} />
            </div>
            <Dialog open={no} onClose={() => setNo(false)} title="Say no to this proposal?"><No token={p.token} done={() => setNo(false)} /></Dialog>
        </SiteLayout>
    );
}

const Part = ({ title, children }: { title: string; children: ReactNode }) => <section><h2 className="mb-4 text-2xl">{title}</h2>{children}</section>;
const Box = ({ title, children }: { title: string; children: ReactNode }) => <section className="border-l-4 border-gold bg-wash p-5 sm:p-7"><h2 className="text-2xl">{title}</h2><div className="mt-2 text-lg">{children}</div></section>;
const Row = ({ l, v }: { l: string; v: string }) => <div className="flex justify-between gap-4"><dt>{l}</dt><dd>{v}</dd></div>;

function Accept({ p, no }: { p: Props['proposal']; no: () => void }) {
    const f = useForm({ name: '', role: '', agree: false, hash: p.hash ?? '' });
    const errors = f.errors as Record<string, string>;
    return <form className="mt-7 space-y-5" onSubmit={(e) => { e.preventDefault(); f.transform((d) => ({ ...d, hash: p.hash ?? '' })); f.post(`/proposals/${p.token}/accept`, { preserveScroll: true, onSuccess: () => window.scrollTo({ top: 0 }) }); }}><h3 className="text-xl">Accept and sign</h3><div className="grid gap-5 sm:grid-cols-2"><Field label="Your full name" required autoComplete="name" maxLength={120} value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} error={f.errors.name} /><Field label="Your job title" required autoComplete="organization-title" maxLength={120} value={f.data.role} onChange={(e) => f.setData('role', e.target.value)} error={f.errors.role} /></div>{f.data.name.trim().length > 2 && <p className="border-b-2 border-navy pb-1 font-display text-2xl text-navy italic" aria-hidden>{f.data.name}</p>}<Tick checked={f.data.agree} onChange={(e) => f.setData('agree', e.target.checked)} error={f.errors.agree}>I accept this proposal and its terms for {p.for}, and I am allowed to sign.</Tick>{errors.sign && <div role="alert" className="font-medium text-red">{errors.sign} <button type="button" className="underline" onClick={() => router.reload()}>Reload</button></div>}<div className="flex flex-wrap items-center gap-4"><Button type="submit" busy={f.processing}>Accept and sign</Button><button type="button" className="link min-h-11" onClick={no}>No, thank you</button></div><p className="text-sm text-muted">We record your name, the time and your internet address, and email you a copy.</p></form>;
}

function No({ token, done }: { token: string; done: () => void }) {
    const f = useForm({ reason: '' });
    return <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post(`/proposals/${token}/decline`, { preserveScroll: true, onSuccess: done }); }}><Area label="Would you tell us why?" optional rows={3} maxLength={500} value={f.data.reason} onChange={(e) => f.setData('reason', e.target.value)} error={f.errors.reason} /><div className="flex flex-wrap gap-3"><Button kind="line" type="submit" busy={f.processing}>Say no</Button><Button kind="line" onClick={done}>Go back</Button></div></form>;
}

function Talk({ token, comments }: { token: string; comments: Props['comments'] }) {
    const f = useForm({ body: '' });
    return <section className="border-t border-line pt-8"><h2 className="text-2xl">Questions</h2>{comments.length > 0 && <ul className="mt-4 space-y-4">{comments.map((c) => <li key={c.id} className={cx('max-w-[85%] rounded-box p-4', c.mine ? 'ml-auto bg-blue-wash' : 'bg-wash')}><p className="whitespace-pre-line">{c.body}</p><p className="mt-1 text-sm text-muted">{c.mine ? 'You' : c.name}, {dayTime(c.when)}</p></li>)}</ul>}<form className="mt-4 space-y-4" onSubmit={(e) => { e.preventDefault(); f.post(`/proposals/${token}/comment`, { preserveScroll: true, onSuccess: () => f.reset() }); }}><Area label="Ask us anything about this" rows={3} maxLength={3000} value={f.data.body} onChange={(e) => f.setData('body', e.target.value)} error={f.errors.body} /><Button type="submit" kind="line" busy={f.processing}>Send the question</Button></form><p className="mt-6 text-sm text-muted">This page is private. Share its address only with people who may see it.</p></section>;
}
