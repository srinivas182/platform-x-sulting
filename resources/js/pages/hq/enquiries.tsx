import { Empty, Select, Tag, cx } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { dayTime, useShared } from '@/lib/shared';
import { Link, router } from '@inertiajs/react';

type E = { id: number; reference: string; name: string; email: string; phone: string | null; company: string | null; message: string; service: string | null; sector: string | null; source: { landed?: string; from?: string | null; campaign?: string | null; channel?: string | null; page?: string | null } | null; mayMarket: boolean; status: string; when: string; replied: string | null; result: { href: string; score: number } | null };
type Props = { enquiries: { data: E[]; next_page_url: string | null; prev_page_url: string | null }; counts: Record<string, number>; statuses: Record<string, string>; status: string };

export default function Enquiries({ enquiries, counts, statuses, status }: Props) {
    const { me } = useShared();
    const can = me?.can.includes('leads.edit');
    const total = Object.values(counts).reduce((a, b) => a + Number(b), 0);
    return (
        <HqLayout title="Enquiries" lead="Everyone who asked for help on the website, newest first.">
            <nav aria-label="Filter" className="mb-5 flex flex-wrap gap-2">{[['', `All (${total})`], ...Object.entries(statuses).map(([k, l]) => [k, `${l} (${counts[k] ?? 0})`])].map(([k, l]) => <Link key={k} href={k ? `/hq/enquiries?status=${k}` : '/hq/enquiries'} aria-current={status === k ? 'true' : undefined} className={cx('flex min-h-11 items-center rounded-ctl border-[1.5px] px-4 font-medium', status === k ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}>{l}</Link>)}</nav>
            {enquiries.data.length ? <ul className="space-y-4">{enquiries.data.map((e) => (
                <li key={e.id} className="panel grid gap-x-8 gap-y-4 p-5 sm:p-6 lg:grid-cols-[1fr_260px]">
                    <div className="min-w-0"><div className="flex flex-wrap items-center gap-3"><h2 className="text-lg">{e.name}{e.company && `, ${e.company}`}</h2>{e.status === 'new' && <Tag tone="warn">{statuses.new}</Tag>}</div>
                        <p className="text-sm text-muted">{dayTime(e.when)}, {e.reference}{e.service && `. About ${e.service}`}{e.sector && `. ${e.sector}`}</p>
                        <p className="mt-3 max-w-3xl break-words whitespace-pre-line">{e.message}</p>
                        {e.result && <p className="mt-2"><a className="link" href={e.result.href} target="_blank" rel="noopener">See their result, {e.result.score} out of 100</a></p>}
                        <p className="mt-3 text-sm text-muted">Came {e.source?.campaign ? `from the campaign “${e.source.campaign}”` : e.source?.from ? `from ${e.source.from}` : 'straight to the website'}, wrote from {e.source?.page ?? 'the website'}. {e.mayMarket ? 'Said yes to tips by email.' : 'Did not ask for tips by email.'}</p>
                    </div>
                    <div className="space-y-3"><p className="break-words"><a className="link" href={`mailto:${e.email}?subject=${encodeURIComponent(`Your enquiry ${e.reference}`)}`}>{e.email}</a></p>{e.phone && <p><a className="link" href={`tel:${e.phone.replace(/[^\d+]/g, '')}`}>{e.phone}</a></p>}{can && <Select label="Where is it now?" value={e.status} onChange={(x) => router.put(`/hq/enquiries/${e.id}`, { status: x.target.value }, { preserveScroll: true })}>{Object.entries(statuses).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select>}</div>
                </li>
            ))}</ul> : <Empty title={status ? 'Nothing here' : 'No enquiries yet'}>{status ? 'Choose another group above.' : 'When someone sends the form on the website, it is saved here first and then emailed to you.'}</Empty>}
            {(enquiries.prev_page_url || enquiries.next_page_url) && <div className="mt-5 flex justify-between">{enquiries.prev_page_url ? <Link href={enquiries.prev_page_url} className="link">Newer</Link> : <span />}{enquiries.next_page_url && <Link href={enquiries.next_page_url} className="link">Older</Link>}</div>}
        </HqLayout>
    );
}
