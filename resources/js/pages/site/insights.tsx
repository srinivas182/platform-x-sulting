import { ArticleRow, Hero, Wide } from '@/components/site/parts';
import type { Article } from '@/components/site/types';
import { cx } from '@/components/ui';
import SiteLayout from '@/layouts/site';
import { useState } from 'react';

export default function Insights({ articles, kinds }: { articles: Article[]; kinds: Record<string, string> }) {
    const [kind, setKind] = useState('');
    const used = Object.entries(kinds).filter(([k]) => articles.some((a) => a.kindId === k));
    const shown = articles.filter((a) => !kind || a.kindId === kind);
    return (
        <SiteLayout>
            <Hero title="Useful, short and checked" text="Articles, research and guides for people who run a business. Every one names its author, its reviewer and its sources." />
            <Wide className="py-12 sm:py-16">
                {used.length > 1 && <div role="group" aria-label="Show" className="mb-6 flex flex-wrap gap-2">{[['', 'Everything'], ...used].map(([k, l]) => <button key={k} type="button" aria-pressed={kind === k} onClick={() => setKind(k)} className={cx('min-h-11 rounded-ctl border-[1.5px] px-4 font-medium', kind === k ? 'border-navy bg-navy text-white' : 'border-field hover:border-navy')}>{l}</button>)}</div>}
                {shown.length ? <ul>{shown.map((a) => <ArticleRow key={a.href} a={a} />)}</ul> : <div className="max-w-xl"><h2 className="text-2xl">Our first pieces are being checked</h2><p className="mt-2 text-lg text-muted">We publish only what we can stand behind. Come back soon.</p></div>}
            </Wide>
        </SiteLayout>
    );
}
