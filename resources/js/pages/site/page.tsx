import { Blocks } from '@/components/site/blocks';
import type { Block, SiteData } from '@/components/site/types';
import SiteLayout from '@/layouts/site';
import { useEffect, useState } from 'react';

export default function Page({ blocks: start, data, editing }: { blocks: Block[]; data: SiteData; editing?: boolean }) {
    const [blocks, setBlocks] = useState(start);
    useEffect(() => { if (!editing) setBlocks(start); }, [start, editing]);
    useEffect(() => {
        if (!editing) return;
        const hear = (e: MessageEvent) => {
            if (e.origin !== window.location.origin || e.source !== window.parent) return;
            if (e.data?.blocks) setBlocks(e.data.blocks);
            if (e.data?.show) document.getElementById(`b-${e.data.show}`)?.scrollIntoView({ block: 'center' });
        };
        window.addEventListener('message', hear);
        window.parent.postMessage({ ready: true }, window.location.origin);
        return () => window.removeEventListener('message', hear);
    }, [editing]);
    if (editing) {
        return (
            <SiteLayout bare>
                {blocks.map((b, n) => (
                    <div key={b.id} id={`b-${b.id}`} className="cursor-pointer outline-offset-[-4px] hover:outline-4 hover:outline-b-blue" onClickCapture={(e) => { e.preventDefault(); e.stopPropagation(); window.parent.postMessage({ pick: b.id }, window.location.origin); }}>
                        <Blocks blocks={n === 0 ? [b] : [{ ...b }]} data={data} editing />
                    </div>
                ))}
            </SiteLayout>
        );
    }
    return <SiteLayout><Blocks blocks={blocks} data={data} /></SiteLayout>;
}
