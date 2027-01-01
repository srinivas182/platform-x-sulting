import { Brackets, ButtonLink, Logo, Slogan } from '@/components/ui';
import { useShared } from '@/lib/shared';
import { Head } from '@inertiajs/react';

export default function Soon() {
    const { brand } = useShared();
    return (
        <main className="on-dark flex min-h-dvh flex-col items-center justify-center gap-10 bg-navy px-4 py-12 text-white">
            <Head title={brand.name} />
            <Logo className="h-14" />
            <Brackets className="w-full max-w-xl"><div className="bg-white p-8 text-ink sm:p-10"><h1 className="text-3xl">We are getting ready</h1><p className="mt-3 mb-7 text-lg">Our new website opens soon. If something cannot wait, tell us now and a person will reply.</p><ButtonLink href="/contact">Talk to us</ButtonLink></div></Brackets>
            <Slogan className="text-lg" />
        </main>
    );
}
