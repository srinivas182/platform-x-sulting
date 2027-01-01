import type { Meta } from '@/components/site/types';
import { ButtonLink, cx, Logo, Notice, Slogan } from '@/components/ui';
import { useShared } from '@/lib/shared';
import { Head, Link, usePage } from '@inertiajs/react';
import { Menu, MessageCircleQuestion, X } from 'lucide-react';
import { lazy, type ReactNode, Suspense, useCallback, useEffect, useState } from 'react';

const Assistant = lazy(() => import('@/components/site/assistant'));

/** These always exist. Every other link shows only once its page is published. */
const fixed = ['/book', '/checks', '/services', '/sectors', '/insights', '/contact'];
const all = [['/checks', 'Free checks'], ['/services', 'Services'], ['/sectors', 'Sectors'], ['/how-we-work', 'How we work'], ['/insights', 'Insights'], ['/about', 'About']];

/** A small button. The assistant itself loads only when someone opens it. */
function Helper() {
    const [open, setOpen] = useState(false);
    const close = useCallback(() => { setOpen(false); setTimeout(() => document.getElementById('ask-us')?.focus()); }, []);
    return open ? <Suspense><Assistant onClose={close} /></Suspense> : <button id="ask-us" type="button" onClick={() => setOpen(true)} className="fixed right-4 bottom-4 z-40 flex min-h-12 items-center gap-2 rounded-full border-2 border-navy bg-white px-5 font-semibold text-navy shadow-lg hover:bg-wash sm:right-6 sm:bottom-6"><MessageCircleQuestion size={20} aria-hidden />Ask a question</button>;
}

export default function SiteLayout({ children, bare, quiet }: { children: ReactNode; bare?: boolean; quiet?: boolean }) {
    const { brand, me } = useShared();
    const { url, props } = usePage();
    const meta = props.meta as Meta;
    const path = url.split(/[?#]/)[0];
    const ready = ([h]: string[]) => !!bare || fixed.includes(h) || (props.pages as string[]).includes(h.slice(1));
    const links = all.filter(ready);
    const talk = props.canBook ? '/book' : '/contact';
    const [open, setOpen] = useState(false);
    useEffect(() => {
        const esc = (e: KeyboardEvent) => e.key === 'Escape' && setOpen(false);
        window.addEventListener('keydown', esc);
        return () => window.removeEventListener('keydown', esc);
    }, []);
    const on = (h: string) => path === h || path.startsWith(h + '/');
    return (
        <div className="flex min-h-dvh flex-col">
            <Head title={path === '/' ? `${brand.name}: ${meta.title}` : `${meta.title} | ${brand.name}`} />
            <a href="#main" className="sr-only z-50 rounded bg-gold px-4 py-2 font-semibold text-navy focus:not-sr-only focus:absolute focus:top-2 focus:left-2">Skip to the page</a>
            {me?.can.includes('content.view') && !bare && <div className="bg-gold px-4 py-2 text-center text-sm font-medium text-navy">You are signed in, so you also see work that is not live. <Link href="/hq" className="font-semibold underline underline-offset-2">Back to HQ</Link></div>}
            <header className="on-dark relative z-30 bg-navy text-white">
                <div className="mx-auto flex h-[76px] max-w-6xl items-center gap-7 px-4 sm:px-6">
                    <Link href="/" className="mr-auto"><Logo className="h-9 sm:h-11" /></Link>
                    {!quiet && <><nav aria-label="Main" className="hidden gap-7 lg:flex">{links.map(([h, l]) => <Link key={h} href={h} aria-current={on(h) ? 'page' : undefined} className={cx('py-2 hover:text-gold', on(h) && 'text-gold')}>{l}</Link>)}</nav>
                    <ButtonLink href={talk} className="hidden sm:inline-flex">Talk to us</ButtonLink>
                    <button type="button" className="grid size-11 place-items-center lg:hidden" aria-expanded={open} aria-controls="menu" aria-label={open ? 'Close menu' : 'Open menu'} onClick={() => setOpen(!open)}>{open ? <X size={26} /> : <Menu size={26} />}</button></>}{quiet && <a href={`mailto:${brand.email}`} className="hidden underline underline-offset-3 sm:inline">{brand.email}</a>}
                </div>
                {open && <nav id="menu" aria-label="Main" className="absolute inset-x-0 top-full border-t border-navy-3 bg-navy px-4 pb-6 lg:hidden"><ul>{[...links, [talk, 'Talk to us']].map(([h, l]) => <li key={h}><Link href={h} onClick={() => setOpen(false)} className="flex min-h-13 items-center border-b border-navy-3 text-lg">{l}</Link></li>)}</ul></nav>}
            </header>
            <main id="main" className="flex-1">{children}</main>
            <footer className="on-dark bg-navy text-[#c9d4e6]">
                <div className={`mx-auto max-w-6xl px-4 sm:px-6 ${quiet ? 'py-7' : 'py-14'}`}>
                    {!quiet && <div className="grid gap-10 md:grid-cols-[1.5fr_1fr_1fr]">
                        <div><Logo className="h-11" /><p className="mt-5 text-lg text-white"><Slogan /></p><p className="mt-4"><a href={`mailto:${brand.email}`} className="underline underline-offset-3 hover:text-white">{brand.email}</a></p></div>
                        {[[['/checks', 'Free checks'], ['/services', 'Services'], ['/sectors', 'Sectors'], ['/insights', 'Insights'], ['/how-we-work', 'How we work']], [['/about', 'About us'], ['/partners', 'Partners and alliances'], ['/governance', 'Governance and independence'], ['/refer', 'Share and Earn']]].map((col, n) => <nav key={n} aria-label={n ? 'Company' : 'Help'} className={col.some(ready) ? '' : 'hidden'}><ul>{col.filter(ready).map(([h, l]) => <li key={h}><Link href={h} className="inline-flex min-h-10 items-center hover:text-white hover:underline">{l}</Link></li>)}</ul></nav>)}
                    </div>}
                    <div className={cx('flex flex-wrap gap-x-7 gap-y-1 text-sm', !quiet && 'mt-10 border-t border-navy-3 pt-6')}><span>© {new Date().getFullYear()} {brand.name}</span>{[['/privacy', 'Privacy'], ['/terms', 'Terms']].filter(ready).map(([h, l]) => <Link key={h} href={h} className="hover:text-white">{l}</Link>)}<Link href="/privacy-request" className="hover:text-white">Your information</Link><span className="md:ml-auto">No tracking cookies on this website</span></div>
                </div>
            </footer>
            {!quiet && !!props.assistant && <Helper />}
            <Notice />
        </div>
    );
}
