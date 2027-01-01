import { Brackets, Button } from '@/components/ui';
import SiteLayout from '@/layouts/site';
import { useShared } from '@/lib/shared';
import { router } from '@inertiajs/react';
import { useState } from 'react';

export default function Stop({ token, stopped }: { token: string; stopped: boolean }) {
    const { brand } = useShared();
    const [busy, setBusy] = useState(false);
    return (
        <SiteLayout quiet>
            <section className="on-dark bg-navy px-4 py-12 sm:px-6 sm:py-20"><div className="mx-auto max-w-xl"><Brackets><div className="light bg-white p-6 text-ink sm:p-9">{stopped ? <div role="status"><h1 className="text-3xl">You will get no more tips</h1><p className="mt-3 text-lg">It is done, and it works from now on. We still write about work you asked us to do, such as an invoice.</p><p className="mt-4">Changed your mind? Tick the box the next time you use a check or write to us.</p></div> : <><h1 className="text-3xl">Stop our emails?</h1><p className="mt-3 mb-6 text-lg">You will get no more tips and news from {brand.name}. We still write about work you asked us to do.</p><Button busy={busy} className="w-full" onClick={() => router.post(`/stop/${token}`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Stop these emails</Button></>}</div></Brackets></div></section>
        </SiteLayout>
    );
}
