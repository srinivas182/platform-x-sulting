import { useShared } from '@/lib/shared';
import { router } from '@inertiajs/react';

export type Shared = { name: string | null; pays: boolean; days: number; kept: boolean; code: string } | null | undefined;

/** Tells a visitor who sent them, and says plainly if that person may be paid. */
export function From({ from: f }: { from: Shared }) {
    const { brand, me } = useShared();
    if (!f) return null;
    return <div className="border-b border-line bg-wash"><div className="mx-auto flex max-w-6xl flex-wrap items-center gap-x-5 gap-y-1 px-4 py-2.5 sm:px-6"><p><b>{f.name ?? 'Someone you know'}</b> shared this with you.{f.pays && ` They may earn a fee if you become a client of ${brand.name}. It costs you nothing.`}</p>{f.days > 0 && !f.kept && !me && <button type="button" className="link min-h-11" onClick={() => router.post('/s/keep', {}, { preserveScroll: true })}>Remember this for {f.days} days</button>}</div></div>;
}
