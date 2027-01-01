import { Send } from '@/components/upload';
import { Brackets, Button, Tag } from '@/components/ui';
import { type Item, type Message, type Paper, Stages, Thread, type Work } from '@/components/work';
import PortalLayout from '@/layouts/portal';
import { day } from '@/lib/shared';
import { router } from '@inertiajs/react';
import { Check, Download } from 'lucide-react';

type Props = { work: Work & { job: string | null; until: string | null }; items: Item[]; papers: (Paper & { mine: boolean; note: string | null })[]; messages: Message[]; stages: Record<string, string> };
const said = { draft: ['plain', 'With the team'], review: ['warn', 'Being reviewed'], returned: ['bad', 'Needs a change'], shared: ['good', 'Shared with the client'] } as const;

export default function Assignment({ work: w, items, papers, messages, stages }: Props) {
    const open = items.filter((i) => i.status === 'open');
    return (
        <PortalLayout title={w.title} lead={`For ${w.client}${w.owner ? `. Led by ${w.owner}` : ''}${w.until ? `. You can open this until ${day(w.until)}` : ''}`} head={<Stages stages={stages} now={w.stage} dark />}>
            <div className="grid items-start gap-7 lg:grid-cols-2">
                <div className="min-w-0 space-y-7">
                    <Brackets><section className="bg-white p-5 sm:p-7"><h2 className="text-lg text-muted">Your part</h2><p className="mt-1 font-display text-xl font-semibold text-navy">{w.job ?? 'The team will tell you what they need.'}</p></section></Brackets>
                    <section className="panel p-5 sm:p-6"><h2 className="text-lg">Your tasks</h2>{items.length ? <ul className="mt-2 divide-y divide-line">{[...open, ...items.filter((i) => i.status !== 'open')].map((i) => <li key={i.id} className="flex flex-wrap items-center justify-between gap-3 py-3"><span className="min-w-0 flex-1 basis-48"><b>{i.title}</b>{i.body && <span className="block">{i.body}</span>}<span className="block text-sm text-muted">{i.status === 'done' ? `Done ${day(i.done!)}` : i.due ? `${i.late ? 'Late since' : 'By'} ${day(i.due)}` : 'No date set'}</span></span>{i.status === 'done' ? <Tag tone="good">Done</Tag> : <Button small kind="line" onClick={() => router.post(`/portal/${w.id}/items/${i.id}`, { yes: true }, { preserveScroll: true })}><Check size={17} aria-hidden />Done<span className="sr-only">: {i.title}</span></Button>}</li>)}</ul> : <p className="mt-2 text-muted">Nothing yet. You will get an email.</p>}</section>
                    <section className="panel p-5 sm:p-6"><h2 className="mb-3 text-lg">Documents</h2><Send partner to={`/portal/${w.id}/papers`} />{papers.length > 0 && <ul className="mt-4 divide-y divide-line">{papers.map((p) => <li key={p.id} className="py-3"><div className="flex flex-wrap items-start justify-between gap-2"><b>{p.title}</b>{p.mine && <Tag tone={said[p.status][0]}>{said[p.status][1]}</Tag>}</div>{p.body && <p className="whitespace-pre-line">{p.body}</p>}{p.note && <p className="mt-1 rounded-ctl bg-gold-wash p-3 text-gold-deep">{p.note}</p>}{p.file && <a className="link inline-flex min-h-11 items-center gap-2 break-all" href={`/portal/${w.id}/papers/${p.id}`}><Download size={18} className="shrink-0" aria-hidden />{p.file}</a>}</li>)}</ul>}</section>
                </div>
                <section className="min-w-0"><h2 className="mb-4 text-xl">Messages with the team</h2><Thread messages={messages} to={`/portal/${w.id}/messages`} empty="Only you and the team can read these. The client cannot." /></section>
            </div>
        </PortalLayout>
    );
}
