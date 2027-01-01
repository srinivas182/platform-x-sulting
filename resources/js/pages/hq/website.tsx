import { Button, ButtonLink, Dialog, Field, Tag } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { dayTime, useShared } from '@/lib/shared';
import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

export type PageSummary = { id: number; name: string; path: string; title: string; live: boolean; changed: boolean; scheduled: string | null; review: string | null; updated: string; canPublish: boolean };

export function PageTags({ p }: { p: PageSummary }) {
    return <span className="flex flex-wrap gap-1.5">{p.live ? <Tag tone="good">Live</Tag> : <Tag>Draft</Tag>}{p.changed && <Tag tone="warn">Changes not live</Tag>}{p.scheduled && <Tag tone="info">Goes live {dayTime(p.scheduled)}</Tag>}{p.review && <Tag tone="warn">{p.review} asked for a review</Tag>}</span>;
}

export default function Website({ pages }: { pages: PageSummary[] }) {
    const { me } = useShared();
    const edit = me?.can.includes('content.edit');
    const [open, setOpen] = useState(false);
    const f = useForm({ name: '' });
    const sorted = [...pages].sort((a, b) => Number(!!b.review) - Number(!!a.review));
    return (
        <HqLayout title="Website" lead="Every page visitors can see. Drafts stay private until an administrator publishes them." action={edit && <Button onClick={() => setOpen(true)}>Add a page</Button>}>
            <ul className="panel divide-y divide-line">{sorted.map((p) => (
                <li key={p.id} className="flex flex-wrap items-center gap-x-6 gap-y-3 px-5 py-4 sm:px-6">
                    <div className="min-w-0 flex-1 basis-60"><h2 className="text-lg">{edit ? <Link href={`/hq/website/${p.id}`} className="hover:underline">{p.name}</Link> : p.name}</h2><p className="text-sm text-muted">{p.path}. Changed {dayTime(p.updated)}</p></div>
                    <PageTags p={p} />
                    <span className="flex gap-2">{p.live && <a className="btn btn-line btn-sm" href={p.path} target="_blank" rel="noopener" aria-label={`View ${p.name} on the website`}>View</a>}<ButtonLink small kind="line" href={edit ? `/hq/website/${p.id}` : `/hq/website/${p.id}/preview`}>{edit ? 'Edit' : 'Preview'}<span className="sr-only"> {p.name}</span></ButtonLink></span>
                </li>
            ))}</ul>
            <Dialog open={open} onClose={() => setOpen(false)} title="Add a page"><form className="space-y-5" onSubmit={(e) => { e.preventDefault(); f.post('/hq/website'); }}><Field autoFocus required label="Page name" help="Its web address is made from this name." value={f.data.name} onChange={(e) => f.setData('name', e.target.value)} error={f.errors.name} /><Button type="submit" busy={f.processing} className="w-full">Create the page</Button></form></Dialog>
        </HqLayout>
    );
}
