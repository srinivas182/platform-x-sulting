import { Empty } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { show, type Unit } from '@/lib/numbers';
import { Link } from '@inertiajs/react';
import { Download } from 'lucide-react';

type Props = { number: { key: string; label: string; unit: Unit; how: string; now: boolean; add: string; value: number | null }; rows: { href: string | null; title: string; line: string; value: number }[]; n: number; period: string; text: string; back: string };
const adds: Record<string, string> = { sum: 'The number is the sum of these records.', mean: 'The number is the average of these records.', middle: 'The number is the middle one of these records.', top: 'The number is the largest of these.' };

export default function Report({ number: d, rows, n, period, text, back }: Props) {
    return (
        <HqLayout title={d.label} lead={<><Link className="link" href={`/hq/reports?view=${back}&period=${period}`}>Reports</Link>. {d.now ? 'Today' : text}</>} action={<a className="btn btn-line" href={`/hq/reports.csv?number=${d.key}&period=${period}`}><Download size={17} aria-hidden />Spreadsheet</a>}>
            <section className="panel mb-6 p-5 sm:p-6"><p className="font-display text-4xl font-semibold text-navy">{show(d.unit, d.value)}</p><p className="mt-2 max-w-2xl">{d.how} {rows.length > 0 && adds[d.add]}</p></section>
            {rows.length ? <ul className="panel divide-y divide-line">{rows.map((r, i) => { const body = <><span className="min-w-0 flex-1"><b className={r.href ? 'group-hover:underline' : undefined}>{r.title}</b><span className="block text-sm text-muted">{r.line}</span></span><b className={r.value < 0 ? 'text-red tabular-nums' : 'tabular-nums'}>{show(d.unit, r.value)}</b></>; return <li key={i}>{r.href ? <Link href={r.href} className="group flex min-h-14 items-center gap-4 px-5 py-3 hover:bg-wash sm:px-6">{body}</Link> : <div className="flex min-h-14 items-center gap-4 px-5 py-3 sm:px-6">{body}</div>}</li>; })}</ul> : <Empty title="Nothing in this time">Choose a longer time on the report.</Empty>}
            {n > rows.length && <p className="mt-4 text-muted">These are the first {rows.length} of {n}. The spreadsheet has all of them.</p>}
        </HqLayout>
    );
}
