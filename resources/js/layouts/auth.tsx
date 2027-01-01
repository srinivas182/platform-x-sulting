import { Brackets, Logo, Notice, Slogan } from '@/components/ui';
import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';

export default function AuthLayout({ title, lead, children, wide }: { title: string; lead?: ReactNode; children: ReactNode; wide?: boolean }) {
    return (
        <div className="flex min-h-dvh flex-col bg-navy px-4 py-8 text-white">
            <Head title={title} />
            <header className="on-dark mx-auto w-full max-w-5xl"><a href="/" className="inline-block"><Logo className="h-11" /></a></header>
            <main className={`mx-auto my-auto w-full py-10 ${wide ? 'max-w-3xl' : 'max-w-lg'}`}>
                <Brackets>
                    <div className="rounded-sm bg-white p-6 text-ink sm:p-9">
                        <h1 className="text-2xl sm:text-[28px]">{title}</h1>
                        {lead && <p className="mt-2 text-muted">{lead}</p>}
                        <div className="mt-6">{children}</div>
                    </div>
                </Brackets>
            </main>
            <footer className="text-center"><Slogan /></footer>
            <Notice />
        </div>
    );
}
