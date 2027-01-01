import { Select } from '@/components/ui';
import { useState } from 'react';

export type GuideText = { id: string; name: string; html: string };

/** The text comes from our own files, never from a person, so it is safe to show as it is. */
export default function Guide({ guides }: { guides: GuideText[] }) {
    const [at, setAt] = useState(guides[0]?.id);
    const g = guides.find((x) => x.id === at) ?? guides[0];
    return <div className="max-w-3xl">{guides.length > 1 && <div className="mb-5 max-w-xs"><Select label="Guide for" value={at} onChange={(e) => setAt(e.target.value)}>{guides.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</Select></div>}{g && <article className="panel guide p-5 sm:p-8" dangerouslySetInnerHTML={{ __html: g.html }} />}</div>;
}
