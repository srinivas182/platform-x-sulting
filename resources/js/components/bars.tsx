import { cx } from '@/components/ui';
import { show, type Unit } from '@/lib/numbers';
import { useState } from 'react';

/** One bar for each month, with the amount on hover or focus and the same numbers in a table. */
export function Months({ label, unit, rows }: { label: string; unit: Unit; rows: { month: string; value: number }[] }) {
    const [at, setAt] = useState<number | null>(null);
    const [table, setTable] = useState(false);
    const top = nice(Math.max(...rows.map((r) => r.value), 0));
    const now = at ?? rows.length - 1;
    return (
        <section className="panel p-5 sm:p-6"><div className="flex flex-wrap items-start justify-between gap-2"><div><h2 className="text-lg">{label}</h2><p aria-live="polite"><b className="font-display text-xl text-navy">{show(unit, rows[now].value)}</b> <span className="text-muted">in {rows[now].month}{now === rows.length - 1 && ', so far'}</span></p></div><button type="button" className="link min-h-11" aria-pressed={table} onClick={() => setTable(!table)}>{table ? 'Show the chart' : 'Show as a table'}</button></div>
            {table ? <table className="mt-3 w-full max-w-md"><thead><tr className="border-b border-line text-left"><th className="py-2 font-semibold">Month</th><th className="py-2 text-right font-semibold">Amount</th></tr></thead><tbody>{rows.map((r) => <tr key={r.month} className="border-b border-line"><td className="py-1.5">{r.month}</td><td className="py-1.5 text-right tabular-nums">{show(unit, r.value)}</td></tr>)}</tbody></table>
                : <div className="mt-4 flex gap-3"><div className="flex h-44 w-16 shrink-0 flex-col justify-between text-right text-xs text-muted" aria-hidden>{[top, top / 2, 0].map((v) => <span key={v} className="-my-2 leading-4">{show(unit, v)}</span>)}</div><div className="min-w-0 flex-1"><div className="relative h-44" onMouseLeave={() => setAt(null)}><div className="absolute inset-0 flex flex-col justify-between" aria-hidden><i className="block h-px bg-line" /><i className="block h-px bg-line" /><i className="block h-px bg-field" /></div><ol className="absolute inset-0 flex items-stretch" aria-label={label}>{rows.map((r, n) => <li key={r.month} className="h-full min-w-0 flex-1"><button type="button" aria-label={`${r.month}: ${show(unit, r.value)}`} onMouseEnter={() => setAt(n)} onFocus={() => setAt(n)} onBlur={() => setAt(null)} className="flex h-full w-full items-end justify-center px-px"><span className={cx('block w-full max-w-6 rounded-t', n === now ? 'bg-navy' : 'bg-blue')} style={{ height: `${r.value > 0 ? Math.max(1.5, (r.value / top) * 100) : 0}%` }} /></button></li>)}</ol></div><div className="mt-1.5 flex text-xs text-muted" aria-hidden>{rows.map((r, n) => <span key={r.month} className={cx('min-w-0 flex-1 text-center', n % 2 === 1 && 'max-sm:invisible')}>{r.month.slice(0, 3)}</span>)}</div></div></div>}
        </section>
    );
}

/** The next round number above the largest bar, so the scale is easy to read. */
function nice(v: number): number {
    if (v <= 0) return 2;
    const p = 10 ** Math.floor(Math.log10(v));
    return Math.max(2, ([1, 2, 4, 5, 10].find((x) => x * p >= v) ?? 10) * p);
}
