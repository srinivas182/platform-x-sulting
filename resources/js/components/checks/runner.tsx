import { Button, cx, Select } from '@/components/ui';
import { ArrowLeft, Check } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { type Answers, type Q, visible } from './logic';

type Props = { questions: Q[]; sectors: { slug: string; name: string }[]; saveAs?: string; onReach?: (id: string) => void; onDone: (a: Answers, sector: string) => void; busy?: boolean; error?: string; doneLabel?: string };
const digits = (v: string) => v.replace(/\D/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',');

/** One question at a time. Answers stay on this device until the last one. */
export function Runner({ questions, sectors, saveAs, onReach, onDone, busy, error, doneLabel = 'See my result' }: Props) {
    const [sector, setSector] = useState('');
    const [answers, setAnswers] = useState<Answers>({});
    const [at, setAt] = useState(-1);
    const [back, setBack] = useState(false);
    const heading = useRef<HTMLHeadingElement>(null);
    const moved = useRef(false);
    const shown = visible(questions, answers, sector);
    const q = shown[at];

    useEffect(() => {
        if (!saveAs) return;
        try {
            const s = JSON.parse(localStorage.getItem(saveAs) ?? 'null');
            if (s && typeof s.at === 'number' && s.at >= 0) { setAnswers(s.answers ?? {}); setSector(s.sector ?? ''); setAt(Math.min(s.at, visible(questions, s.answers ?? {}, s.sector ?? '').length - 1)); setBack(true); }
        } catch { /* Private browsing may refuse storage. The check still works. */ }
    }, [saveAs, questions]);
    useEffect(() => {
        if (!saveAs || at < 0) return;
        try { localStorage.setItem(saveAs, JSON.stringify({ answers, sector, at })); } catch { /* as above */ }
    }, [saveAs, answers, sector, at]);
    useEffect(() => {
        if (q) onReach?.(q.id);
        if (moved.current) heading.current?.focus();
        moved.current = true;
        // Only when the question changes.
        // eslint-disable-next-line
    }, [at]);

    const go = (next: Answers) => {
        const list = visible(questions, next, sector);
        if (at + 1 >= list.length) onDone(Object.fromEntries(list.map((x) => [x.id, next[x.id] ?? null])), sector);
        else setAt(at + 1);
    };
    const choose = (v: string) => { const next = { ...answers, [q.id]: v }; setAnswers(next); setTimeout(() => go(next), 220); };
    const restart = () => { setAnswers({}); setSector(''); setAt(-1); setBack(false); if (saveAs) try { localStorage.removeItem(saveAs); } catch { /* as above */ } };

    if (!q) {
        return (
            <form className="space-y-6" onSubmit={(e) => { e.preventDefault(); setAt(0); }}>
                <Select label="What kind of business is it?" optional help="Some questions change for your sector." value={sector} onChange={(e) => setSector(e.target.value)}><option value="">Any sector</option>{sectors.map((s) => <option key={s.slug} value={s.slug}>{s.name}</option>)}</Select>
                <Button type="submit" className="w-full sm:w-auto">Start the check</Button>
            </form>
        );
    }
    const raw = answers[q.id];
    const last = at + 1 >= shown.length;
    return (
        <div>
            <div className="mb-7 flex items-center gap-4">
                <button type="button" aria-label="Back" onClick={() => setAt(at - 1)} className="-ml-2 grid size-11 place-items-center rounded-ctl hover:bg-wash"><ArrowLeft size={22} /></button>
                <div role="progressbar" aria-label="Progress" aria-valuemin={0} aria-valuemax={shown.length} aria-valuenow={at} className="h-2.5 flex-1 overflow-hidden rounded-full bg-[#e6ebf3]"><div className="h-full bg-b-green transition-[width] duration-300" style={{ width: `${((at + 1) / shown.length) * 100}%` }} /></div>
                <span className="text-sm whitespace-nowrap text-muted">{at + 1} of {shown.length}</span>
            </div>
            <h2 ref={heading} tabIndex={-1} id="question" className="text-[22px] leading-snug outline-none sm:text-[28px]">{q.text}</h2>
            {q.help && <p className="mt-2 text-muted">{q.help}</p>}
            {q.type === 'choice' ? (
                <div role="group" aria-labelledby="question" className="mt-6 grid gap-3">{q.options.map((o) => <button key={o.id} type="button" aria-pressed={raw === o.id} disabled={busy} onClick={() => choose(o.id)} className={cx('flex min-h-14 items-center justify-between gap-4 rounded-ctl border-[1.5px] px-5 py-3 text-left text-lg font-medium', raw === o.id ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy hover:bg-wash')}>{o.label}{raw === o.id && <Check size={21} aria-hidden />}</button>)}</div>
            ) : (
                <form className="mt-6" onSubmit={(e) => { e.preventDefault(); const next = { ...answers, [q.id]: raw ?? (q.type === 'slider' ? q.min : null) }; setAnswers(next); go(next); }}>
                    {q.type === 'slider' ? <><p className="font-display text-4xl font-semibold text-navy" aria-hidden>{raw ?? q.min}{q.unit}</p><input type="range" aria-labelledby="question" aria-valuetext={`${raw ?? q.min}${q.unit}`} min={q.min} max={q.max} value={Number(raw ?? q.min)} onChange={(e) => setAnswers({ ...answers, [q.id]: Number(e.target.value) })} className="mt-2 h-11 w-full accent-blue" /><div className="flex justify-between text-sm text-muted" aria-hidden><span>{q.min}{q.unit}</span><span>{q.max}{q.unit}</span></div></>
                        : <div className="relative max-w-sm">{q.type === 'money' && <span className="absolute top-1/2 left-4 -translate-y-1/2 text-xl text-muted" aria-hidden>R</span>}<input aria-labelledby="question" inputMode="numeric" autoComplete="off" value={raw == null ? '' : digits(String(raw))} onChange={(e) => { const v = e.target.value.replace(/\D/g, '').slice(0, 13); setAnswers({ ...answers, [q.id]: v ? Number(v) : null }); }} className={cx('field py-3.5 text-xl', q.type === 'money' && 'pl-10')} /></div>}
                    <div className="mt-7 flex flex-wrap gap-3"><Button type="submit" busy={busy} disabled={q.type !== 'slider' && raw == null}>{last ? doneLabel : 'Next'}</Button>{!q.required && <Button kind="line" disabled={busy} onClick={() => { const next = { ...answers, [q.id]: null }; setAnswers(next); go(next); }}>Skip this</Button>}</div>
                </form>
            )}
            {error && <p role="alert" className="mt-5 font-medium text-red">{error}</p>}
            {back && <p className="mt-7 text-sm text-muted">Welcome back. We kept your place on this device. <button type="button" onClick={restart} className="link min-h-10">Start again</button></p>}
        </div>
    );
}
