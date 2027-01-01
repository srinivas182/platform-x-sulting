import type { Q } from '@/components/checks/logic';
import { Runner } from '@/components/checks/runner';
import { From, type Shared } from '@/components/site/from';
import { Brackets } from '@/components/ui';
import SiteLayout from '@/layouts/site';
import { send } from '@/lib/send';
import { router, usePage } from '@inertiajs/react';
import { useCallback, useRef, useState } from 'react';

type Props = { check: { name: string; slug: string; question: string; intro: string; version: number; questions: Q[] }; sectors: { slug: string; name: string }[]; from?: Shared };

export default function Check({ check: c, sectors, from }: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    const [busy, setBusy] = useState(false);
    const seen = useRef(new Set<string>());
    const key = `check:${c.slug}:${c.version}`;
    const reach = useCallback((id: string) => { if (!seen.current.has(id)) { seen.current.add(id); void send('POST', `/checks/${c.slug}/reached`, { question: id }).catch(() => undefined); } }, [c.slug]);
    return (
        <SiteLayout>
            <From from={from} />
            <section className="on-dark bg-navy px-4 pt-8 pb-16 sm:px-6 sm:pt-12 sm:pb-24">
                <div className="mx-auto max-w-3xl">
                    <h1 className="text-[32px] leading-tight text-white sm:text-5xl">{c.question}</h1>
                    <p className="mt-3 mb-8 text-lg text-[#c9d4e6]">{c.intro}</p>
                    <Brackets><div className="light min-h-[360px] bg-white p-5 text-ink sm:p-9"><Runner questions={c.questions} sectors={sectors} saveAs={key} onReach={reach} busy={busy} error={errors.answers ?? errors.sector} onDone={(answers, sector) => { setBusy(true); router.post(`/checks/${c.slug}`, { answers, sector }, { preserveScroll: true, onSuccess: () => { try { localStorage.removeItem(key); } catch { /* nothing to clear */ } }, onFinish: () => setBusy(false) }); }} /></div></Brackets>
                    <p className="mt-5 text-[#a9b7cd]">We do not ask for your name to show your result. Answers without a name are deleted after 90 days.</p>
                </div>
            </section>
        </SiteLayout>
    );
}
