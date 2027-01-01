import { cx } from '@/components/ui';
import { rand } from '@/lib/shared';
import type { Result } from './logic';

const ring = { low: 'var(--color-b-red)', middle: '#f5a800', good: 'var(--color-b-green)' };
const word = { low: 'text-red', middle: 'text-gold-deep', good: 'text-green' };

export function ScoreCard({ r }: { r: Result }) {
    const len = 2 * Math.PI * 50;
    return (
        <div className="grid items-center gap-7 sm:grid-cols-[190px_1fr]">
            <div className="text-center"><svg viewBox="0 0 120 120" className="mx-auto w-44" role="img" aria-label={`Score ${r.score} out of 100. ${r.band.label}`}><circle cx="60" cy="60" r="50" fill="none" stroke="#e6ebf3" strokeWidth="12" />{r.score > 0 && <circle cx="60" cy="60" r="50" fill="none" stroke={ring[r.band.tone]} strokeWidth="12" strokeDasharray={`${(r.score / 100) * len} ${len}`} transform="rotate(-90 60 60)" strokeLinecap="round" />}<text x="60" y="68" textAnchor="middle" fontFamily="Poppins" fontWeight="600" fontSize="35" fill="#0c172b">{r.score}</text><text x="60" y="84" textAnchor="middle" fontSize="10.5" fill="#52607a">out of 100</text></svg><p className={cx('mt-1 font-display text-lg font-semibold', word[r.band.tone])}>{r.band.label}</p></div>
            <dl className="space-y-3">{r.areas.map((a) => <div key={a.id} className="grid grid-cols-[56px_1fr_auto] items-center gap-3"><dt className={cx(r.gap?.id === a.id && 'font-semibold')}>{a.label}</dt><dd className="contents"><span className="h-3 overflow-hidden rounded-full bg-[#e6ebf3]" aria-hidden><span className={cx('block h-full', r.gap?.id === a.id ? 'bg-b-red' : 'bg-b-blue')} style={{ width: `${a.score ?? 0}%` }} /></span><b className="min-w-7 text-right">{a.score ?? 'Not asked'}</b></dd></div>)}</dl>
        </div>
    );
}

export function Findings({ r }: { r: Result }) {
    return (
        <>
            {r.gap && <section><h2 className="text-2xl sm:text-3xl">Look at {r.gap.label.toLowerCase()} first</h2><p className="mt-3 text-lg">{r.gap.text}</p><div className="mt-5 border-l-[6px] border-gold bg-gold-wash px-5 py-4"><h3 className="text-base">What to do this week</h3><p className="mt-1 text-lg">{r.gap.action}</p></div></section>}
            {r.value && <section><h2 className="text-2xl">{r.value.title}</h2><p className="mt-2 font-display text-[30px] leading-tight font-semibold text-navy sm:text-[40px]">{rand(r.value.low)} to {rand(r.value.high)}</p><p className="mt-2 text-lg">{r.value.text}</p><p className="mt-3 text-muted">This assumes:</p><ul className="list-disc pl-5 text-muted">{r.value.assumptions.map((a) => <li key={a}>{a}</li>)}</ul><p className="mt-2 text-muted">It is an estimate, not a promise.</p></section>}
            {r.noValue && <p className="text-muted">{r.noValue}</p>}
        </>
    );
}
