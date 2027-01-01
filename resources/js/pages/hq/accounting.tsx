import { Button, Empty, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { day, exact } from '@/lib/shared';
import { Link, router } from '@inertiajs/react';

type E = { id: number; type: string; on: string; reference: string; client: string; vat: number; total: number; status: 'waiting' | 'sent' | 'error'; problem: string | null };
const kinds: Record<string, string> = { invoice: 'Invoice', payment: 'Payment received', refund: 'Refund', credit: 'Credit note', writeoff: 'Written off' };

export default function Accounting({ entries, waiting }: { entries: E[]; waiting: number }) {
    // A plain form, because the answer is a file and not a page.
    const token = typeof document === 'undefined' ? '' : decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
    const get = async () => {
        const r = await fetch('/hq/accounting', { method: 'POST', headers: { 'X-XSRF-TOKEN': token } });
        if (!r.ok) return router.reload();
        const a = document.createElement('a');
        a.href = URL.createObjectURL(await r.blob());
        a.download = r.headers.get('content-disposition')?.match(/filename="?([^";]+)/)?.[1] ?? 'accounting.csv';
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 1000);
        router.reload();
    };
    return (
        <HqLayout title="Accounting" lead={<><Link href="/hq/invoices" className="link">Money</Link>. Every invoice, payment, refund and credit note, ready for your accountant.</>} action={waiting > 0 && <Button onClick={get}>Download {waiting} new {waiting === 1 ? 'entry' : 'entries'}</Button>}>
            <p className="mb-5 max-w-3xl">The file opens in Excel and can be imported into most accounting programs. Each entry is given once. A direct link comes when the accounting program is chosen.</p>
            {entries.length ? <div className="panel relative overflow-x-auto" tabIndex={0} role="region" aria-label="Accounting entries"><table className="w-full min-w-[720px] text-left"><thead><tr className="border-b border-line text-sm">{['Date', 'What', 'Client', 'VAT', 'Total', ''].map((h, n) => <th key={n} scope="col" className={n === 3 || n === 4 ? 'px-5 py-3 text-right' : 'px-5 py-3'}>{h || <span className="sr-only">Status</span>}</th>)}</tr></thead><tbody className="divide-y divide-line">{entries.map((e) => <tr key={e.id}><td className="px-5 py-3 whitespace-nowrap">{day(e.on)}</td><td className="px-5 py-3">{kinds[e.type]}<span className="block text-sm text-muted">{e.reference}</span></td><td className="px-5 py-3">{e.client}</td><td className="px-5 py-3 text-right whitespace-nowrap">{exact(e.vat)}</td><td className="px-5 py-3 text-right font-semibold whitespace-nowrap">{exact(e.total)}</td><td className="px-5 py-3">{e.status === 'sent' ? <Tag tone="good">Given</Tag> : e.status === 'error' ? <Tag tone="bad">{e.problem ?? 'Problem'}</Tag> : <Tag tone="warn">Waiting</Tag>}</td></tr>)}</tbody></table></div> : <Empty title="Nothing yet">The first entry appears when an invoice goes out.</Empty>}
        </HqLayout>
    );
}
