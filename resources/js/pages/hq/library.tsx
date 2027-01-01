import { Button, ButtonLink, Dialog, Empty, Field, Select, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { dayTime, useShared } from '@/lib/shared';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

type A = { id: number; title: string; kind: string; author: string | null; sector: string | null; live: boolean; href: string; missing: number; updated: string };

export default function Library({ articles, kinds }: { articles: A[]; kinds: Record<string, string> }) {
    const { me } = useShared();
    const edit = me?.can.includes('content.edit');
    const [open, setOpen] = useState(false);
    const f = useForm({ title: '', kind: 'article' });
    const button = edit && <Button onClick={() => setOpen(true)}>Write something</Button>;
    return (
        <HqLayout title="Library" lead="Articles, research, guides and client stories. Each needs an author, and its sources or the client’s approval." action={articles.length > 0 && button}>
            {articles.length ? <ul className="panel divide-y divide-line">{articles.map((a) => <li key={a.id} className="flex flex-wrap items-center gap-x-6 gap-y-3 px-5 py-4 sm:px-6"><div className="min-w-0 flex-1 basis-64"><h2 className="text-lg">{a.title}</h2><p className="text-sm text-muted">{a.kind}{a.sector && ` for ${a.sector}`}{a.author ? `, by ${a.author}` : ''}. Changed {dayTime(a.updated)}</p></div>{a.live ? <Tag tone="good">Live</Tag> : a.missing ? <Tag tone="warn">{a.missing} still to add</Tag> : <Tag tone="info">Ready to publish</Tag>}<ButtonLink small kind="line" href={edit ? `/hq/library/${a.id}` : a.href}>{edit ? 'Edit' : 'Read'}<span className="sr-only"> {a.title}</span></ButtonLink></li>)}</ul>
                : <Empty title="Start with what clients ask you most" action={button}>One honest answer to a real question is worth more than ten general articles.</Empty>}
            <Dialog open={open} onClose={() => setOpen(false)} title="Write something"><form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post('/hq/library'); }}><Field autoFocus required label="Title" value={f.data.title} onChange={(e) => f.setData('title', e.target.value)} error={f.errors.title} /><Select label="What is it?" value={f.data.kind} onChange={(e) => f.setData('kind', e.target.value)}>{Object.entries(kinds).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select><Button type="submit" busy={f.processing} className="w-full">Start writing</Button></form></Dialog>
        </HqLayout>
    );
}
