import { Area, Button, cx, Tag } from '@/components/ui';
import { dayTime, money } from '@/lib/shared';
import { useForm, usePage } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import { type ReactNode, useState } from 'react';

export type Note = { id: number; mine: boolean; name: string; body: string; when: string };
export const lineTone = { waiting: 'plain', ready: 'warn', approved: 'info', paid: 'good', cancelled: 'plain' } as const;

/** Three or four amounts side by side, and two by two on a phone. */
export function Amounts({ items }: { items: [string, number, string?][] }) {
    return <dl className={cx('panel grid grid-cols-2 gap-x-5 gap-y-4 px-5 py-5 sm:px-6', items.length === 3 ? 'sm:grid-cols-3' : 'lg:grid-cols-4')}>{items.map(([l, v, tell]) => <div key={l}><dt className="text-sm text-muted">{l}</dt><dd><b className={cx('font-display text-xl font-semibold sm:text-2xl', v < 0 ? 'text-red' : 'text-navy')}>{money(v)}</b>{tell && <span className="block text-sm text-muted">{tell}</span>}</dd></div>)}</dl>;
}

/** Questions about one line, next to the line. */
export function Notes({ notes, to, asker, beside }: { notes: Note[]; to: string; asker: 'person' | 'team'; beside?: ReactNode }) {
    const open = notes.length > 0 && !notes[notes.length - 1].mine;
    const [show, setShow] = useState(asker === 'team' && open);
    const f = useForm({ body: '' });
    return <div className="mt-2">
        <div className="flex flex-wrap gap-x-5"><button type="button" aria-expanded={show} className="link min-h-11 text-left" onClick={() => setShow(!show)}>{notes.length ? `${notes.length === 1 ? 'One message' : `${notes.length} messages`}${open ? (asker === 'team' ? ', waiting for your answer' : ', we answered') : ''}` : asker === 'team' ? 'Write to them' : 'Ask about this line'}</button>{beside}</div>
        {show && <div className="mt-1 rounded-ctl bg-wash p-4">{notes.length > 0 && <ul className="mb-4 space-y-3">{notes.map((n) => <li key={n.id}><p className="break-words whitespace-pre-line">{n.body}</p><p className="text-sm text-muted">{n.mine ? 'You' : n.name}, {dayTime(n.when)}</p></li>)}</ul>}<form className="space-y-3" onSubmit={(e) => { e.preventDefault(); f.post(to, { preserveScroll: true, onSuccess: () => f.reset() }); }}><Area label={asker === 'team' ? 'Your answer' : 'Your question'} rows={2} maxLength={2000} value={f.data.body} onChange={(e) => f.setData('body', e.target.value)} error={f.errors.body} /><Button small kind="line" type="submit" busy={f.processing} disabled={!f.data.body.trim()}>Send</Button></form></div>}
    </div>;
}

/** An error that belongs to the page and not to one box. */
export function PageError({ name }: { name: string }) {
    const e = (usePage().props.errors as Record<string, string>)[name];
    return e ? <p role="alert" className="mb-5 flex gap-2 rounded-ctl bg-red-wash p-4 font-medium text-red"><CircleAlert size={20} className="mt-0.5 shrink-0" aria-hidden />{e}</p> : null;
}

export const Status = ({ s, names }: { s: keyof typeof lineTone; names: Record<string, string> }) => <Tag tone={lineTone[s]}>{names[s]}</Tag>;
