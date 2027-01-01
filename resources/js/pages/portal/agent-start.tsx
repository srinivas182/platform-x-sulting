import { Brackets, Button, cx, Empty } from '@/components/ui';
import PortalLayout from '@/layouts/portal';
import { useForm } from '@inertiajs/react';
import { Check, CircleAlert } from 'lucide-react';
import { useState } from 'react';

type Lesson = { id: string; title: string; text: string[]; questions: { ask: string; options: string[] }[]; done: string | null };
type Props = { status: string; reason: string | null; lessons: Lesson[] };

/** Training comes before the first lead. One lesson at a time. */
export default function AgentStart({ status, reason, lessons }: Props) {
    const first = lessons.find((l) => !l.done);
    const [open, setOpen] = useState<string | null>(null);
    if (status !== 'training') return <PortalLayout title={status === 'suspended' ? 'Your access is closed' : 'Your application'}><Empty title={status === 'suspended' ? 'You cannot open your leads right now' : 'Your page is not open'}>{status === 'suspended' ? <>{reason} Everything you earned stays yours: <a className="link" href="/portal/earnings">see your earnings</a>.</> : 'Write to us at the address below and we will help.'}</Empty></PortalLayout>;
    const now = lessons.find((l) => l.id === (open ?? first?.id));
    const done = lessons.filter((l) => l.done).length;
    return (
        <PortalLayout title={first ? 'Your training' : 'Training finished'} lead={first ? `${lessons.length} short lessons, about three minutes each. Then we open your page.` : 'We check everything and open your page. You get an email.'} head={<div role="progressbar" aria-label="Lessons finished" aria-valuemin={0} aria-valuemax={lessons.length} aria-valuenow={done} className="grid max-w-md grid-cols-5 gap-2">{lessons.map((l) => <span key={l.id} className={cx('h-2 rounded-full', l.done ? 'bg-b-green' : l === first ? 'bg-gold' : 'bg-navy-3')} />)}</div>}>
            <div className="grid items-start gap-7 lg:grid-cols-[260px_1fr]">
                <nav aria-label="Lessons" className="panel p-2"><ol>{lessons.map((l, n) => <li key={l.id}><button type="button" disabled={!l.done && l !== first} aria-current={now === l ? 'step' : undefined} onClick={() => setOpen(l.id)} className={cx('flex min-h-11 w-full items-center gap-3 rounded-ctl px-3 text-left font-medium disabled:text-muted', now === l && 'bg-blue-wash')}><span className={cx('grid size-7 shrink-0 place-items-center rounded-full text-sm', l.done ? 'bg-green-wash text-green' : 'bg-[#e9eef6] text-navy')}>{l.done ? <Check size={16} aria-label="Finished" /> : n + 1}</span>{l.title}</button></li>)}</ol></nav>
                {now ? <One key={now.id} l={now} next={() => setOpen(null)} /> : <Brackets><section className="bg-white p-6 sm:p-8"><h2 className="text-2xl">Well done</h2><p className="mt-2">You finished every lesson. You can read them again at any time.</p></section></Brackets>}
            </div>
        </PortalLayout>
    );
}

function One({ l, next }: { l: Lesson; next: () => void }) {
    const f = useForm<{ lesson: string; answers: (number | null)[] }>({ lesson: l.id, answers: l.questions.map(() => null) });
    const e = f.errors as Record<string, string>;
    return <Brackets><section className="bg-white p-5 sm:p-8"><h2 className="text-2xl">{l.title}</h2><div className="mt-3 max-w-[68ch] space-y-3">{l.text.map((t) => <p key={t}>{t}</p>)}</div>
        {!l.done && <form className="mt-7 space-y-6 border-t border-line pt-6" onSubmit={(x) => { x.preventDefault(); f.post('/portal/agent/lesson', { preserveScroll: 'errors', onSuccess: next }); }}>{l.questions.map((q, n) => <fieldset key={q.ask}><legend className="font-semibold">{q.ask}</legend><div className="mt-2 space-y-2">{q.options.map((o, i) => <label key={o} className={cx('flex min-h-11 cursor-pointer items-center gap-3 rounded-ctl border-[1.5px] px-4 py-2 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-blue', f.data.answers[n] === i ? 'border-navy bg-blue-wash' : 'border-field hover:border-navy')}><input type="radio" className="size-5 shrink-0 accent-blue" name={`q${n}`} checked={f.data.answers[n] === i} onChange={() => { f.setData('answers', f.data.answers.map((v, k) => (k === n ? i : v))); f.clearErrors(`answers.${n}` as 'answers'); }} />{o}</label>)}</div>{e[`answers.${n}`] && <p role="alert" className="mt-2 flex gap-2 font-medium text-red"><CircleAlert size={18} className="mt-0.5 shrink-0" aria-hidden />{e[`answers.${n}`]}</p>}</fieldset>)}<Button type="submit" busy={f.processing} disabled={f.data.answers.includes(null)}>Check my answers</Button></form>}
    </section></Brackets>;
}
