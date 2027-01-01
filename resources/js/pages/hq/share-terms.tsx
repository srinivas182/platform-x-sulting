import { Area, Brackets, Button, Field, Tag, Tick } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { dayTime } from '@/lib/shared';
import { Link, useForm } from '@inertiajs/react';

type Props = { now: { version: number; body: string; checkedBy: string; by: string; when: string } | null; draft: string; open: boolean; rates: { label: string; value: string }[]; agreed: number };

export default function ShareTerms({ now, draft, open, agreed }: Props) {
    const f = useForm({ body: draft, checked_by: '', sure: false });
    return (
        <HqLayout title="Share and Earn terms" lead={<Link href="/hq/referrals" className="link">Referrals</Link>} action={open ? <Tag tone="good">Earning is open</Tag> : <Tag tone="warn">Earning is closed</Tag>}>
            <form className="grid items-start gap-6 xl:grid-cols-[1fr_370px]" onSubmit={(e) => { e.preventDefault(); f.post('/hq/share-terms', { preserveScroll: true, onSuccess: () => f.reset('checked_by', 'sure') }); }}>
                <section className="panel p-5 sm:p-6"><Area label="The terms" help="Plain words. People read this before they agree." rows={24} maxLength={20000} value={f.data.body} onChange={(e) => f.setData('body', e.target.value)} error={f.errors.body} /></section>
                <Brackets><section className="space-y-4 bg-white p-5 sm:p-6"><h2 className="text-lg">{now ? `Version ${now.version} is in force` : 'Nothing is published yet'}</h2><p className="text-muted">{now ? `Checked by ${now.checkedBy}. Published by ${now.by}, ${dayTime(now.when)}. ${agreed === 1 ? 'One person' : `${agreed} people`} agreed.` : 'These words are our draft. A South African lawyer must check them first.'}</p>{!open && <p className="rounded-ctl bg-gold-wash p-3 text-gold-deep">Earning opens only when terms are published and <Link className="font-semibold underline" href="/hq/settings">every rate is approved</Link>.</p>}<Field label="Which lawyer checked these words?" required maxLength={160} value={f.data.checked_by} onChange={(e) => f.setData('checked_by', e.target.value)} error={f.errors.checked_by} /><Tick checked={f.data.sure} onChange={(e) => f.setData('sure', e.target.checked)} error={f.errors.sure}>A lawyer approved exactly this text</Tick><Button type="submit" busy={f.processing} className="w-full">Publish {now ? 'a new version' : 'the terms'}</Button>{now && <p className="text-sm text-muted">Everyone must agree again before they can earn. What they already earned does not change.</p>}</section></Brackets>
            </form>
        </HqLayout>
    );
}
