import { Button } from '@/components/ui';
import { Plus, Trash2 } from 'lucide-react';

/** A short list, one item in each box. */
export function ListEditor({ label, items, set, error, add = 'Add a line' }: { label: string; items: string[]; set: (x: string[]) => void; error?: string; add?: string }) {
    return <fieldset><legend className="font-semibold">{label}</legend>{error && <p className="font-medium text-red">{error}</p>}<div className="mt-2 space-y-2">{items.map((x, n) => <div key={n} className="flex gap-1"><textarea rows={1} aria-label={`${label}, line ${n + 1}`} maxLength={300} value={x} onChange={(e) => set(items.map((y, i) => (i === n ? e.target.value.replace(/\n/g, ' ') : y)))} className="field field-sizing-content min-h-0 resize-none" /><button type="button" aria-label={`Remove line ${n + 1} of ${label}`} onClick={() => set(items.filter((_, i) => i !== n))} className="grid size-11 shrink-0 place-items-center"><Trash2 size={18} /></button></div>)}</div><Button small kind="line" className="mt-2" disabled={items.length >= 30} onClick={() => set([...items, ''])}><Plus size={17} aria-hidden />{add}</Button></fieldset>;
}
