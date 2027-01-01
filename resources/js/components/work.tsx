import { Area, Button, cx } from '@/components/ui';
import { day, dayTime, money } from '@/lib/shared';
import { Link, useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';

export type Work = { id: number; reference: string; title: string; client: string; service: string | null; stage: string; owner: string | null; due: string | null; next: string | null; nextOn: string | null; closed: string | null };
export type Item = { id: number; kind: 'task' | 'milestone' | 'approval' | 'decision' | 'risk' | 'issue'; stage: string; title: string; body: string | null; who: string | null; memberId: number | null; level: 'low' | 'medium' | 'high' | null; due: string | null; late: boolean; shared: boolean; status: 'open' | 'done' | 'refused'; answer: string | null; by: string | null; done: string | null; forMe?: boolean };
export type Paper = { id: number; finding: boolean; title: string; body: string | null; file: string | null; status: 'draft' | 'review' | 'returned' | 'shared'; side: 'team' | 'partner' | 'client'; by: string; reviewer: string | null; when: string };
export type Value = { id: number; title: string; kind: string; kindId: string; often: 'once' | 'year'; start: string; method: string; ownerName: string; found: number; approved: number | null; approvedBy: string | null; result: number | null; resultNote: string | null; resultOn: string | null; proof: string | null; query: string | null; status: 'found' | 'approved' | 'result' | 'realised' | 'rejected'; reason: string | null; by: string | null; when: string | null };
export type Message = { id: number; mine: boolean; name: string; body: string; when: string };
export const valueTone = { found: 'plain', approved: 'info', result: 'warn', realised: 'good', rejected: 'plain' } as const;
export const perYear = (v: { often: string }) => (v.often === 'year' ? ' a year' : '');

/** Where the work is. Short bars on a phone, names on a wide screen. */
export function Stages({ stages, now, dark }: { stages: Record<string, string>; now: string; dark?: boolean }) {
    const keys = Object.keys(stages);
    const at = keys.indexOf(now);
    return (
        <div>
            <p className={cx('mb-2 font-semibold sm:hidden', dark && 'text-white')}>{stages[now]}<span className={cx('font-normal', dark ? 'text-[#c9d4e6]' : 'text-muted')}>, stage {at + 1} of {keys.length}</span></p>
            <ol className="grid grid-cols-7 gap-1.5 sm:gap-2.5" aria-label="Stages">{keys.map((k, n) => <li key={k} aria-current={n === at ? 'step' : undefined}><span className={cx('block h-2 rounded-full', n < at || now === 'closed' ? 'bg-b-green' : n === at ? 'bg-gold' : dark ? 'bg-navy-3' : 'bg-line')} /><span className={cx('mt-1.5 hidden items-center gap-1 text-sm sm:flex', n === at ? (dark ? 'font-semibold text-white' : 'font-semibold text-navy') : dark ? 'text-[#a9b7cd]' : 'text-muted')}>{n < at && <Check size={15} aria-hidden />}{stages[k]}{n < at && <span className="sr-only"> finished</span>}</span><span className="sr-only sm:hidden">{stages[k]}</span></li>)}</ol>
        </div>
    );
}

export function Tabs({ base, now, tabs, label = 'Parts of this work', first = 'now' }: { label?: string; first?: string; base: string; now: string; tabs: [string, string, number?][] }) {
    return <nav aria-label={label} className="mb-6 -mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0"><ul className="flex gap-1 border-b border-line">{tabs.map(([k, l, n]) => <li key={k}><Link href={k === first ? base : `${base}?tab=${k}`} preserveScroll preserveState aria-current={now === k ? 'page' : undefined} className={cx('flex min-h-12 items-center gap-2 border-b-[3px] px-3.5 font-semibold whitespace-nowrap', now === k ? 'border-navy text-navy' : 'border-transparent text-muted hover:text-navy')}>{l}{!!n && <span className="min-w-6 rounded-full bg-gold px-1.5 text-center text-sm text-navy">{n}<span className="sr-only"> waiting</span></span>}</Link></li>)}</ul></nav>;
}

/** Found, approved and realised. Yearly and one-time amounts are never added together. */
export function ValueSums({ values }: { values: Value[] }) {
    const live = values.filter((v) => v.status !== 'rejected');
    const row = (often: 'once' | 'year') => { const x = live.filter((v) => v.often === often); return { found: x.reduce((a, v) => a + v.found, 0), approved: x.reduce((a, v) => a + (v.approved ?? 0), 0), realised: x.reduce((a, v) => a + (v.status === 'realised' ? v.result ?? 0 : 0), 0), any: x.length > 0 }; };
    return <SumRows rows={(['year', 'once'] as const).map((often) => ({ often, ...row(often) })).filter((r) => r.any)} />;
}

export type Sum = { often: 'year' | 'once'; found: number; approved: number; realised: number };
export function SumRows({ rows }: { rows: Sum[] }) {
    if (!rows.length) return null;
    return <div className="panel divide-y divide-line">{rows.map((r) => <dl key={r.often} className="grid grid-cols-2 gap-x-4 gap-y-3 px-5 py-4 sm:grid-cols-[130px_1fr_1fr_1fr] sm:px-6"><dt className="col-span-2 self-center font-semibold sm:col-span-1">{r.often === 'year' ? 'Every year' : 'One time'}</dt>{([['Found', r.found, 'text-navy'], ['Approved', r.approved, 'text-navy'], ['Realised', r.realised, 'text-green']] as const).map(([l, v, c]) => <dd key={l}><span className="block text-sm text-muted">{l}</span><b className={cx('font-display text-xl font-semibold sm:text-2xl', c)}>{money(v)}</b></dd>)}</dl>)}</div>;
}

export function ValueFacts({ v, file }: { v: Value; file: string }) {
    const rows: [string, React.ReactNode][] = [['Where it stands today', v.start], ['How we worked it out', v.method], ['Who makes it happen', v.ownerName]];
    if (v.approvedBy) rows.push(['Approved', `${money(v.approved ?? 0)}${perYear(v)}, by ${v.approvedBy}`]);
    if (v.result !== null) rows.push(['Result', <>{money(v.result)}{perYear(v)}, measured {day(v.resultOn!)}. {v.resultNote} {v.proof && <a className="link" href={file}>Open the proof</a>}</>]);
    if (v.by) rows.push(['Confirmed', `By ${v.by}, ${dayTime(v.when!)}`]);
    if (v.query) rows.push(['The client asked', v.query]);
    if (v.reason) rows.push(['Why not', v.reason]);
    return <dl className="mt-3 grid gap-x-6 gap-y-2 sm:grid-cols-[190px_1fr]">{rows.map(([k, x]) => <div key={k} className="sm:contents"><dt className="text-sm text-muted sm:text-base">{k}</dt><dd className="break-words">{x}</dd></div>)}</dl>;
}

export function Thread({ messages, to, thread, off, empty }: { messages: Message[]; to: string; thread?: number | null; off?: boolean; empty: string }) {
    const f = useForm({ body: '', thread: thread ?? null });
    return (
        <div>
            {messages.length ? <ul className="space-y-4">{messages.map((m) => <li key={m.id} className={cx('w-fit max-w-[88%] rounded-box px-4 py-3', m.mine ? 'ml-auto bg-blue-wash' : 'border border-line bg-white')}><p className="break-words whitespace-pre-line">{m.body}</p><p className="mt-1 text-sm text-muted">{m.mine ? 'You' : m.name}, {dayTime(m.when)}</p></li>)}</ul> : <p className="text-muted">{empty}</p>}
            {!off && <form className="mt-5 space-y-3" onSubmit={(e) => { e.preventDefault(); f.post(to, { preserveScroll: true, onSuccess: () => f.setData('body', '') }); }}><Area label="Your message" rows={3} maxLength={5000} value={f.data.body} onChange={(e) => f.setData('body', e.target.value)} error={f.errors.body} /><Button type="submit" busy={f.processing} disabled={!f.data.body.trim()}>Send</Button></form>}
        </div>
    );
}
