import { ServiceRow, Wide } from '@/components/site/parts';
import type { Article as A, Card } from '@/components/site/types';
import { Tag } from '@/components/ui';
import SiteLayout from '@/layouts/site';
import { day } from '@/lib/shared';
import { Link } from '@inertiajs/react';

type Full = A & { html: string; role: string | null; sources: { title: string; url: string }[]; reviewer: string | null; draft: boolean };

export default function Article({ article: a, service }: { article: Full; service: Card | null }) {
    return (
        <SiteLayout>
            <article className="py-12 sm:py-16"><Wide><div className="mx-auto max-w-[70ch]">
                <p><Link href="/insights" className="link">Insights</Link> <span className="text-muted">/ {a.kind}</span> {a.draft && <Tag tone="warn">Draft. Only staff can see this</Tag>}</p>
                <h1 className="mt-4 text-[34px] leading-tight tracking-tight sm:text-5xl">{a.title}</h1>
                <p className="mt-5 text-xl text-muted">{a.summary}</p>
                <div className="my-8 border-y border-line py-4">{a.author && <p><b>{a.author}</b>{a.role && `, ${a.role}`}</p>}<p className="text-muted">{a.date && `${day(a.date)}, `}{a.minutes} minute read{a.reviewer && `. Checked by ${a.reviewer}`}</p></div>
                <div className="prose-site text-lg" dangerouslySetInnerHTML={{ __html: a.html }} />
                {a.sources.length > 0 && <section className="mt-12 border-t border-line pt-6"><h2 className="text-xl">Sources</h2><ol className="mt-3 list-decimal space-y-2 pl-5">{a.sources.map((s) => <li key={s.url}><a className="link" href={s.url} rel="noopener">{s.title}</a></li>)}</ol></section>}
            </div></Wide></article>
            {service && <section className="bg-wash py-14"><Wide><h2 className="mb-5 text-[26px]">If this sounds like your business</h2><ul><ServiceRow s={service} /></ul></Wide></section>}
        </SiteLayout>
    );
}
