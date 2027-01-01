import { cx, Logo, Notice } from '@/components/ui';
import { useShared } from '@/lib/shared';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Cable, ShieldCheck, HeartPulse, LifeBuoy, ChartColumn, MessagesSquare, Sparkles, Megaphone, Workflow, HandCoins, UserRoundCheck, HeartHandshake, Share2, Banknote, BriefcaseBusiness, BookOpen, CalendarDays, CircleUser, FileSignature, Building2, Gauge, History, Kanban, Layers, LogOut, Menu, PanelsTopLeft, Plug, Search, Settings, Sun, Users, X } from 'lucide-react';
import { type ReactNode, useEffect, useMemo, useRef, useState } from 'react';

type Item = { label: string; href: string; icon: typeof Sun; needs: string[]; words: string };
export const nav: { group: string; items: Item[] }[] = [
    { group: 'Work', items: [
        { label: 'Today', href: '/hq', icon: Sun, needs: ['hq.access'], words: 'home dashboard launch checklist' },
        { label: 'Ask', href: '/hq/ask', icon: Sparkles, needs: ['hq.access'], words: 'assistant bot claude find summarise draft question help' },
        { label: 'Reports', href: '/hq/reports', icon: ChartColumn, needs: ['reports.founder', 'reports.sales', 'reports.marketing', 'reports.finance', 'reports.delivery'], words: 'dashboard numbers revenue income margin conversion export pdf csv' },
        { label: 'Guide', href: '/hq/guide', icon: LifeBuoy, needs: ['hq.access'], words: 'help how to training learn start' },
        { label: 'Meetings', href: '/hq/meetings', icon: CalendarDays, needs: ['meetings.view'], words: 'calls calendar booking availability times' },
        { label: 'Leads', href: '/hq/leads', icon: Kanban, needs: ['leads.view'], words: 'pipeline board sales enquiries messages hot' },
        { label: 'Proposals', href: '/hq/proposals', icon: FileSignature, needs: ['billing.view', 'proposals.draft'], words: 'quote price sign accept templates terms' },
        { label: 'Client work', href: '/hq/engagements', icon: BriefcaseBusiness, needs: ['engagements.view', 'engagements.work'], words: 'engagement project delivery value findings review partner plan stage' },
        { label: 'Money', href: '/hq/invoices', icon: Banknote, needs: ['billing.view'], words: 'invoices payments overdue refund credit accounting vat' },
        { label: 'Clients', href: '/hq/clients', icon: Building2, needs: ['leads.view'], words: 'companies people contacts customers import export duplicates merge' },
    ] },
    { group: 'Growth', items: [
        { label: 'Campaigns', href: '/hq/campaigns', icon: Megaphone, needs: ['campaigns.view'], words: 'email whatsapp newsletter marketing send audience template unsubscribe' },
        { label: 'Workflows', href: '/hq/workflows', icon: Workflow, needs: ['workflows.view'], words: 'automation follow up rule trigger reminder automatic' },
    ] },
    { group: 'Website', items: [
        { label: 'Pages', href: '/hq/website', icon: PanelsTopLeft, needs: ['content.view'], words: 'website home about edit publish cms' },
        { label: 'Assistant', href: '/hq/assistant', icon: MessagesSquare, needs: ['content.edit'], words: 'bot chat answers visitors questions claude' },
        { label: 'Library', href: '/hq/library', icon: BookOpen, needs: ['content.view'], words: 'articles research insights case study guide' },
        { label: 'Share library', href: '/hq/share', icon: Share2, needs: ['content.view'], words: 'social cards linkedin whatsapp facebook instagram template post' },
        { label: 'Free checks', href: '/hq/checks', icon: Gauge, needs: ['catalogue.view'], words: 'score scoring questions quiz diagnostic prvcs' },
        { label: 'Services and partners', href: '/hq/services', icon: Layers, needs: ['catalogue.view'], words: 'price lead live partner' },
    ] },
    { group: 'Earning', items: [
        { label: 'Agents', href: '/hq/agents', icon: UserRoundCheck, needs: ['agents.view'], words: 'sellers apply training approve suspend target ownership' },
        { label: 'Referrals', href: '/hq/referrals', icon: HeartHandshake, needs: ['referrals.view'], words: 'affiliate share earn terms refer link' },
        { label: 'Commission', href: '/hq/commissions', icon: HandCoins, needs: ['commissions.view'], words: 'earnings approve payouts pay bank statement affiliate agent' },
    ] },
    { group: 'Control', items: [
        { label: 'People', href: '/hq/people', icon: Users, needs: ['people.manage'], words: 'invite staff roles access suspend team' },
        { label: 'Settings', href: '/hq/settings', icon: Settings, needs: ['settings.view'], words: 'commission rate payout brand slogan name terms' },
        { label: 'Outside systems', href: '/hq/outside', icon: Cable, needs: ['integrations.manage'], words: 'api key webhook developer connect accounting zapier' },
        { label: 'Integrations', href: '/hq/integrations', icon: Plug, needs: ['integrations.manage'], words: 'connect email whatsapp paystack claude keys' },
        { label: 'Privacy requests', href: '/hq/privacy', icon: ShieldCheck, needs: ['privacy.manage'], words: 'popia personal information delete export copy consent permission' },
        { label: 'Health', href: '/hq/health', icon: HeartPulse, needs: ['health.view'], words: 'system status errors failed jobs backup virus speed download all data' },
        { label: 'History', href: '/hq/history', icon: History, needs: ['history.view', 'history.money'], words: 'audit log who changed' },
    ] },
];


export default function HqLayout({ title, lead, action, children }: { title: string; lead?: ReactNode; action?: ReactNode; children: ReactNode }) {
    const { me, brand } = useShared();
    const { url, props } = usePage();
    const todo = Number(props.todo ?? 0);
    const path = url.split('?')[0];
    const [menu, setMenu] = useState(false);
    const [find, setFind] = useState(false);
    const groups = useMemo(() => nav.map((g) => ({ ...g, items: g.items.filter((i) => i.needs.some((n) => me?.can.includes(n))) })).filter((g) => g.items.length), [me]);

    useEffect(() => {
        const key = (e: KeyboardEvent) => {
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); setFind(true); }
            if (e.key === 'Escape') setMenu(false);
        };
        window.addEventListener('keydown', key);
        return () => window.removeEventListener('keydown', key);
    }, []);

    // The menu is long, so the page you are on is always in sight.
    useEffect(() => { document.querySelector('aside [aria-current="page"]')?.scrollIntoView({ block: 'center' }); }, [path]);

    const links = (
        <nav aria-label="HQ" className="flex-1 space-y-5 overflow-y-auto px-3 pb-4">
            {groups.map((g) => (
                <div key={g.group}>
                    <p className="px-3 pb-1 text-[13px] text-[#a9b7cd]">{g.group}</p>
                    <ul>{g.items.map((i) => {
                        const on = i.href === '/hq' ? path === '/hq' : path === i.href || path.startsWith(`${i.href}/`) || (i.href === '/hq/referrals' && path.startsWith('/hq/share-terms')) || (i.href === '/hq/commissions' && path.startsWith('/hq/payouts')) || (i.href === '/hq/meetings' && path.startsWith('/hq/meeting-times')) || (i.href === '/hq/engagements' && path.startsWith('/hq/work-plans')) || (i.href === '/hq/invoices' && path.startsWith('/hq/accounting')) || (i.href === '/hq/proposals' && path.startsWith('/hq/proposal-templates')) || (i.href === '/hq/clients' && /^\/hq\/(duplicates|transfer)/.test(path));
                        return <li key={i.href}><Link href={i.href} onClick={() => setMenu(false)} aria-current={on ? 'page' : undefined} className={cx('mb-0.5 flex min-h-11 items-center gap-3 rounded-ctl px-3 font-medium', on ? 'bg-navy-3 text-white' : 'text-[#c9d4e6] hover:bg-navy-2 hover:text-white')}><i.icon size={19} aria-hidden />{i.label}{i.href === '/hq' && todo > 0 && <span className="ml-auto min-w-6 rounded-full bg-gold px-2 text-center text-sm font-semibold text-navy">{todo}<span className="sr-only"> waiting for you</span></span>}</Link></li>;
                    })}</ul>
                </div>
            ))}
        </nav>
    );
    const foot = (
        <div className="border-t border-navy-3 px-3 py-3">
            <Link href="/hq/account" className={cx('flex min-h-11 items-center gap-3 rounded-ctl px-3', path === '/hq/account' ? 'bg-navy-3 text-white' : 'text-[#c9d4e6] hover:bg-navy-2')}><CircleUser size={19} aria-hidden /><span className="min-w-0 truncate">{me?.name}</span></Link>
            <button type="button" onClick={() => router.post('/logout')} className="flex min-h-11 w-full items-center gap-3 rounded-ctl px-3 text-[#c9d4e6] hover:bg-navy-2"><LogOut size={19} aria-hidden />Sign out</button>
        </div>
    );

    return (
        <div className="min-h-dvh bg-wash lg:grid lg:grid-cols-[248px_1fr]">
            <Head title={`${title} | ${brand.name} HQ`} />
            <a href="#main" className="sr-only z-50 rounded bg-gold px-4 py-2 font-semibold focus:not-sr-only focus:absolute focus:top-2 focus:left-2">Skip to the page</a>
            <aside className="on-dark sticky top-0 hidden h-dvh flex-col bg-navy lg:flex"><div className="px-5 py-6"><Logo className="h-10" /></div>{links}{foot}</aside>

            <header className="on-dark sticky top-0 z-30 flex items-center justify-between bg-navy px-4 py-2.5 lg:hidden">
                <Logo className="h-8" />
                <div className="flex gap-1 text-white">
                    <button type="button" onClick={() => setFind(true)} className="grid size-11 place-items-center" aria-label="Find a page"><Search size={22} /></button>
                    <button type="button" onClick={() => setMenu(true)} className="grid size-11 place-items-center" aria-label="Open menu" aria-expanded={menu}><Menu size={24} /></button>
                </div>
            </header>
            {menu && (
                <div className="on-dark fixed inset-0 z-40 flex flex-col bg-navy lg:hidden" role="dialog" aria-modal="true" aria-label="Menu">
                    <div className="flex items-center justify-between px-4 py-2.5"><Logo className="h-8" /><button autoFocus type="button" onClick={() => setMenu(false)} className="grid size-11 place-items-center text-white" aria-label="Close menu"><X size={24} /></button></div>
                    {links}{foot}
                </div>
            )}

            <main id="main" className="min-w-0 px-4 py-6 sm:px-7 lg:px-9">
                <button type="button" onClick={() => setFind(true)} className="mb-6 hidden min-h-11 w-full max-w-md items-center gap-2.5 rounded-ctl border-[1.5px] border-field bg-white px-3.5 text-left text-muted hover:border-navy lg:flex"><Search size={18} aria-hidden />Find a page or setting<kbd className="ml-auto rounded bg-wash px-2 py-0.5 font-sans text-[13px]">Ctrl K</kbd></button>
                <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
                    <div><h1 className="text-[26px] leading-tight sm:text-3xl">{title}</h1>{lead && <p className="mt-1.5 max-w-2xl text-muted">{lead}</p>}</div>
                    {action}
                </div>
                {children}
            </main>
            {find && <Find items={groups.flatMap((g) => g.items)} onClose={() => setFind(false)} />}
            <Notice />
        </div>
    );
}

function Find({ items, onClose }: { items: Item[]; onClose: () => void }) {
    const ref = useRef<HTMLDialogElement>(null);
    const [q, setQ] = useState('');
    const [at, setAt] = useState(0);
    useEffect(() => { ref.current?.showModal(); }, []);
    const words = q.toLowerCase().trim();
    const hits = items.filter((i) => `${i.label} ${i.words}`.toLowerCase().includes(words));
    const go = (i?: Item) => { if (i) { onClose(); router.visit(i.href); } };
    return (
        <dialog ref={ref} onClose={onClose} aria-label="Find a page" className="mx-auto mt-[12dvh] w-[calc(100%-2rem)] max-w-lg rounded-box p-0 text-ink">
            <input autoFocus role="combobox" aria-expanded="true" aria-controls="find-list" aria-activedescendant={hits[at] ? `find-${at}` : undefined} aria-label="Find a page or setting" placeholder="Try “commission” or “invite”" value={q}
                onChange={(e) => { setQ(e.target.value); setAt(0); }}
                onKeyDown={(e) => {
                    if (e.key === 'ArrowDown') { e.preventDefault(); setAt(Math.min(at + 1, hits.length - 1)); }
                    if (e.key === 'ArrowUp') { e.preventDefault(); setAt(Math.max(at - 1, 0)); }
                    if (e.key === 'Enter') { e.preventDefault(); go(hits[at]); }
                }}
                className="w-full border-b border-line px-5 py-4 text-lg outline-none" />
            <ul id="find-list" role="listbox" aria-label="Pages" className="max-h-80 overflow-y-auto p-2">
                {hits.map((i, n) => <li key={i.href} id={`find-${n}`} role="option" aria-selected={n === at} onMouseEnter={() => setAt(n)} onClick={() => go(i)} className={cx('flex min-h-11 cursor-pointer items-center gap-3 rounded-ctl px-3', n === at && 'bg-blue-wash font-semibold')}><i.icon size={19} aria-hidden />{i.label}</li>)}
                {!hits.length && <li className="px-3 py-4 text-muted">Nothing matches “{q}”. Try another word.</li>}
            </ul>
        </dialog>
    );
}
