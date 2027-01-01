import { cx, Logo, Notice } from '@/components/ui';
import { useShared } from '@/lib/shared';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { CircleUser, LogOut } from 'lucide-react';
import type { ReactNode } from 'react';

/** The calm space for clients and partners: one navy header, no side menu. */
export default function PortalLayout({ title, lead, head, children, preview }: { title: string; lead?: ReactNode; head?: ReactNode; children: ReactNode; preview?: number }) {
    const { me, brand } = useShared();
    const { url } = usePage();
    return (
        <div className="flex min-h-dvh flex-col bg-wash">
            <Head title={`${title} | ${brand.name}`} />
            <a href="#main" className="sr-only z-50 rounded bg-gold px-4 py-2 font-semibold focus:not-sr-only focus:absolute focus:top-2 focus:left-2">Skip to the page</a>
            {preview && <p className="bg-gold px-4 py-2 text-center font-medium text-navy">This is what the client sees. Nothing can be pressed here. <Link className="font-semibold underline underline-offset-2" href={`/hq/engagements/${preview}`}>Back to HQ</Link></p>}
            <header className="on-dark bg-navy text-white">
                <div className="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-4 sm:px-6"><Link href={preview ? `/hq/engagements/${preview}` : '/portal?all=1'} aria-label="All my work"><Logo className="h-9" /></Link>{!preview && <div className="flex items-center gap-1"><Link href="/portal/account" className={cx('flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-ctl px-2 hover:bg-navy-2', url.startsWith('/portal/account') && 'bg-navy-3')}><CircleUser size={20} aria-hidden /><span className="sr-only sm:not-sr-only">{me?.name}</span></Link><button type="button" onClick={() => router.post('/logout')} className="flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-ctl px-2 hover:bg-navy-2"><LogOut size={20} aria-hidden /><span className="sr-only sm:not-sr-only">Sign out</span></button></div>}</div>
                <div className="mx-auto max-w-5xl px-4 pt-4 pb-9 sm:px-6 sm:pt-8"><h1 className="text-[28px] leading-tight text-white sm:text-4xl">{title}</h1>{lead && <p className="mt-2 text-[#c9d4e6]">{lead}</p>}{head && <div className="mt-7">{head}</div>}</div>
            </header>
            <main id="main" className="mx-auto w-full max-w-5xl flex-1 px-4 py-7 sm:px-6">{children}</main>
            <footer className="mx-auto w-full max-w-5xl px-4 pb-8 text-sm text-muted sm:px-6"><Link className="link" href="/portal/guide">How this works</Link>. Need help? Write to <a className="link" href={`mailto:${brand.email}`}>{brand.email}</a></footer>
            <Notice />
        </div>
    );
}
