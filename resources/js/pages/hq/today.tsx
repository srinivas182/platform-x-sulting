import { Brackets, ButtonLink, cx, Empty, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { dayTime, useShared } from '@/lib/shared';
import { Link } from '@inertiajs/react';
import { Check, ChevronRight } from 'lucide-react';

type Step = { id: string; title: string; detail: string; done: number; total: number; href: string; action: string };
type Props = { steps: Step[]; needs: { id: number; name: string; why: string; tone: 'bad' | 'warn' | 'info' | 'plain' }[] | null; recent: { id: number; summary: string; who: string; when: string }[] | null };

export default function Today({ steps, needs, recent }: Props) {
    const { me } = useShared();
    const open = steps.filter((s) => s.done < s.total);
    const done = steps.filter((s) => s.done >= s.total);
    const [next, ...later] = open;
    const hour = Number(new Intl.DateTimeFormat('en-GB', { hour: 'numeric', hour12: false, timeZone: 'Africa/Johannesburg' }).format(new Date()));
    const hello = hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';
    return (
        <HqLayout title={`${hello}, ${me?.name.split(' ')[0]}`} lead={steps.length ? (open.length ? `${open.length} ${open.length === 1 ? 'thing stands' : 'things stand'} between you and launch.` : 'Everything here is ready for launch.') : undefined}>
            <div className={recent ? 'grid items-start gap-6 xl:grid-cols-[1.7fr_1fr]' : 'max-w-3xl'}>
                <div>
                    {needs && needs.length > 0 && <section className="panel mb-6 px-5 pt-5 sm:px-6" aria-labelledby="needs"><h2 id="needs" className="text-xl">People waiting for you</h2><ul className="mt-2 divide-y divide-line">{needs.map((n) => <li key={n.id}><Link href={`/hq/leads/${n.id}`} className="group flex min-h-16 items-center gap-4 py-3"><span className={cx('h-10 w-1.5 shrink-0 rounded', { bad: 'bg-b-red', warn: 'bg-b-gold', info: 'bg-b-blue', plain: 'bg-line' }[n.tone])} aria-hidden /><span className="min-w-0 flex-1"><b className="block font-semibold text-navy group-hover:underline">{n.name}</b><span className="text-muted">{n.why}</span></span><ChevronRight size={20} className="text-muted" aria-hidden /></Link></li>)}</ul></section>}
                    {next ? (
                        <Brackets>
                            <section className="bg-white p-6 sm:p-7" aria-labelledby="next">
                                <p className="font-semibold text-blue">Do this next</p>
                                <h2 id="next" className="mt-1 text-2xl">{next.title}</h2>
                                <p className="mt-2 max-w-xl">{next.detail}</p>
                                <div className="mt-5 flex flex-wrap items-center gap-5"><ButtonLink href={next.href}>{next.action}</ButtonLink><Progress step={next} /></div>
                            </section>
                        </Brackets>
                    ) : !needs?.length && <Empty title={steps.length ? 'You are ready' : 'Nothing needs you right now'}>{steps.length ? 'New work will show here as soon as it arrives.' : 'When something is assigned to you, it will show here first.'}</Empty>}
                    {(later.length > 0 || done.length > 0) && (
                        <section className="panel mt-6 px-5 sm:px-6" aria-label="Other launch steps">
                            <ul className="divide-y divide-line">
                                {later.map((s) => <li key={s.id} className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 py-4"><div className="min-w-0 flex-1 basis-64"><h3 className="text-base">{s.title}</h3><p className="text-sm text-muted">{s.detail}</p></div><Progress step={s} /><ButtonLink href={s.href} kind="line" small>{s.action}</ButtonLink></li>)}
                                {done.map((s) => <li key={s.id} className="flex items-center gap-3 py-4"><Check className="text-green" size={20} aria-hidden /><Link href={s.href} className="font-medium hover:underline">{s.title}</Link><span className="ml-auto"><Tag tone="good">Done</Tag></span></li>)}
                            </ul>
                        </section>
                    )}
                </div>
                {recent && (
                    <section className="panel p-5 sm:p-6" aria-labelledby="recent">
                        <h2 id="recent" className="text-lg">Latest changes</h2>
                        {recent.length ? <ul className="mt-3 divide-y divide-line">{recent.map((r) => <li key={r.id} className="py-3"><p>{r.summary}</p><p className="text-sm text-muted">{r.who}, {dayTime(r.when)}</p></li>)}</ul> : <p className="mt-3 text-muted">Changes will show here.</p>}
                        <Link href="/hq/history" className="link mt-3 inline-block">See all history</Link>
                    </section>
                )}
            </div>
        </HqLayout>
    );
}

function Progress({ step }: { step: Step }) {
    return (
        <div className="flex items-center gap-2.5 text-sm text-muted">
            <span className="h-2 w-24 overflow-hidden rounded-full bg-line" aria-hidden><span className="block h-full bg-b-green" style={{ width: `${(step.done / step.total) * 100}%` }} /></span>
            {step.done} of {step.total}
        </div>
    );
}
