import { Cards } from '@/components/share';
import { Tabs } from '@/components/work';
import { Brackets, Button, ButtonLink, cx, Dialog, Empty, Tag, Tick } from '@/components/ui';
import PortalLayout from '@/layouts/portal';
import { type Card, type MyLink } from '@/lib/share';
import { day } from '@/lib/shared';
import { router, useForm } from '@inertiajs/react';
import { Copy } from 'lucide-react';
import { useState } from 'react';

type R = { id: number; reference: string; card: string | null; since: string; state: string; note: string | null; ask: boolean };
type Props = { cards: Card[]; link: MyLink; open: boolean; earns: boolean; rates: { label: string; value: string }[]; terms: { id: number; body: string; version: number; accepted: string | null } | null; states: Record<string, string>; tab: string; referrals: R[] };
const tone: Record<string, 'plain' | 'info' | 'good'> = { check: 'plain', contact: 'info', meeting: 'info', client: 'good', closed: 'plain', expired: 'plain' };

export default function Share({ cards, link, open, earns, rates, terms, states, tab, referrals }: Props) {
    const [copied, setCopied] = useState(false);
    const [ask, setAsk] = useState<R | null>(null);
    const [read, setRead] = useState(false);
    const asks = referrals.filter((r) => r.ask).length;
    return (
        <PortalLayout title="Share and Earn" lead="Send a free check to someone you know. They decide for themselves.">
            <Tabs label="Parts of Share and Earn" base="/portal/share" first="cards" now={tab} tabs={[['cards', 'Cards'], ['referrals', 'Referrals', asks], ['earn', 'Earning']]} />
            {link.paused && <p className="mb-5 rounded-ctl bg-gold-wash p-4 text-gold-deep">Your link is paused, so nothing is counted right now. Write to us at the address below.</p>}
            {tab === 'cards' && <div className="space-y-8"><Cards cards={cards} link={link} /><section className="panel p-5 sm:p-6"><h2 className="text-lg">Your own link</h2><p className="mt-1 break-all">{link.url}</p><div className="mt-3 flex flex-wrap items-center gap-4"><Button small kind="line" onClick={() => navigator.clipboard.writeText(link.url).then(() => setCopied(true))}><Copy size={17} aria-hidden />{copied ? 'Copied' : 'Copy link'}</Button><span className="text-muted">{link.opens === 1 ? 'Opened once' : `Opened ${link.opens} times`}</span></div><div className="mt-3 border-t border-line pt-2"><Tick checked={link.showName} onChange={(e) => router.put('/portal/share', { show_name: e.target.checked }, { preserveScroll: true })}>Show my first name on cards and to people who open my link</Tick></div></section></div>}
            {tab === 'referrals' && (referrals.length ? <><ul className="panel divide-y divide-line">{referrals.map((r) => <li key={r.id} className="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 px-5 py-4 sm:px-6"><div className="min-w-0 flex-1 basis-52"><b>{r.reference}</b><span className="block text-sm text-muted">Since {day(r.since)}{r.card && `, from “${r.card}”`}</span>{r.note && <span className="block text-sm">{r.note}</span>}</div><Tag tone={tone[r.state]}>{states[r.state]}</Tag>{r.ask && <Button small onClick={() => setAsk(r)}>Answer two questions<span className="sr-only"> about {r.reference}</span></Button>}</li>)}</ul><p className="mt-4 text-sm text-muted">We show a number and not a name, to protect the people you refer.</p></> : <Empty title="No referrals yet">When someone finishes a check or writes to us through your link, you see it here. Opening a link alone does not count.</Empty>)}
            {tab === 'earn' && <div className="grid items-start gap-7 lg:grid-cols-[1fr_340px]">
                <div className="space-y-6">
                    <Brackets><section className="bg-white p-5 sm:p-7">{!open ? <><h2 className="text-2xl">Earning is not open yet</h2><p className="mt-2">You can share today. We are finishing the terms, and we will show them here first. Nothing is earned before that.</p></> : terms?.accepted ? <><h2 className="text-2xl">You can earn</h2><p className="mt-2">You agreed on {day(terms.accepted)}. {link.paused ? 'Your link is paused.' : earns && 'When someone you refer becomes a client and pays us, your share appears here.'}</p></> : <><h2 className="text-2xl">Agree to the terms to start earning</h2><p className="mt-2 mb-5">It takes two minutes. Until then you can share, but nothing is earned.</p><Button onClick={() => setRead(true)}>Read the terms</Button></>}</section></Brackets>
                    <section className="panel p-5 sm:p-6"><h2 className="text-lg">Your earnings</h2><p className="mt-2 text-muted">A click, a check or a meeting does not earn. A client’s payment does.</p><ButtonLink small kind="line" className="mt-4" href="/portal/earnings">See my earnings</ButtonLink></section>
                    {terms && <section className="panel p-5 sm:p-6"><h2 className="text-lg">The terms</h2><Button small kind="line" className="mt-3" onClick={() => setRead(true)}>Read version {terms.version}</Button></section>}
                </div>
                <aside className="panel p-5 sm:p-6"><h2 className="text-lg">How it works</h2><ol className="mt-3 list-decimal space-y-2.5 pl-5"><li>You share a card.</li><li>They take a free check and choose for themselves.</li><li>They become a client and pay us.</li><li>We check it, then pay you in rand.</li></ol>{rates.length > 0 && <dl className="mt-5 divide-y divide-line border-t border-line">{rates.map((r) => <div key={r.label} className="flex justify-between gap-4 py-2.5"><dt>{r.label}</dt><dd className="text-right font-semibold">{r.value}</dd></div>)}</dl>}<p className="mt-4 text-sm text-muted">Work for government, claims, law and funding does not earn. Nor does your own company or employer.</p></aside>
            </div>}
            <Dialog open={read} onClose={() => setRead(false)} title={`Share and Earn terms, version ${terms?.version}`} wide>{terms && <Agree terms={terms} done={() => setRead(false)} />}</Dialog>
            <Dialog open={!!ask} onClose={() => setAsk(null)} title={`About ${ask?.reference}`}>{ask && <Declare r={ask} done={() => setAsk(null)} />}</Dialog>
        </PortalLayout>
    );
}

function Agree({ terms, done }: { terms: NonNullable<Props['terms']>; done: () => void }) {
    const f = useForm({ terms: terms.id, agree: false });
    return <div><div className="max-h-[50dvh] overflow-y-auto rounded-ctl border border-line p-4 whitespace-pre-line" tabIndex={0} role="region" aria-label="Terms">{terms.body}</div>{!terms.accepted && <form className="mt-4 space-y-4" onSubmit={(e) => { e.preventDefault(); f.post('/portal/share/terms', { preserveScroll: true, onSuccess: done }); }}><Tick checked={f.data.agree} onChange={(e) => f.setData('agree', e.target.checked)} error={f.errors.agree}>I have read these terms and I agree</Tick><Button type="submit" busy={f.processing}>Agree and start</Button></form>}</div>;
}

function Declare({ r, done }: { r: R; done: () => void }) {
    const f = useForm<{ works_there: boolean | null; public_sector: boolean | null; true: boolean }>({ works_there: null, public_sector: null, true: false });
    const q = (k: 'works_there' | 'public_sector', t: string) => <fieldset><legend className="font-semibold">{t}</legend><div className="mt-2 flex gap-2">{([[true, 'Yes'], [false, 'No']] as const).map(([v, l]) => <label key={l} className={cx('flex min-h-11 cursor-pointer items-center rounded-ctl border-[1.5px] px-5 font-medium has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-blue', f.data[k] === v ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}><input type="radio" name={k} className="sr-only" checked={f.data[k] === v} onChange={() => f.setData(k, v)} />{l}</label>)}</div>{f.errors[k] && <p className="mt-1 font-medium text-red">{f.errors[k]}</p>}</fieldset>;
    return <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post(`/portal/share/referrals/${r.id}`, { preserveScroll: true, onSuccess: done }); }}><p>Good news: someone you referred is now a client. We must ask two things before anything can be paid.</p>{q('works_there', 'Do you, or does someone in your home, work for or own part of that business?')}{q('public_sector', 'Is it a government department or public body?')}<Tick checked={f.data.true} onChange={(e) => f.setData('true', e.target.checked)} error={f.errors.true}>My answers are true</Tick><Button type="submit" busy={f.processing} className="w-full">Send my answers</Button></form>;
}
