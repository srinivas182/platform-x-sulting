import { Area, Brackets, Button, ButtonLink, cx, Field } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { type Draft, type Msg, send, type Task } from '@/lib/chat';
import { Link, router, useForm } from '@inertiajs/react';
import { Check, ChevronRight, Copy } from 'lucide-react';
import { type ReactNode, useEffect, useRef, useState } from 'react';

type Props = { messages: Msg[]; fresh: boolean; ideas: string[]; keep: number };

export default function Ask({ messages, fresh, ideas, keep }: Props) {
    const [list, setList] = useState(messages);
    const [text, setText] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const begun = useRef(!fresh);
    const end = useRef<HTMLDivElement>(null);
    useEffect(() => { if (list.length > messages.length || busy) end.current?.scrollIntoView({ block: 'end', behavior: 'smooth' }); }, [list, busy, messages.length]);
    const ask = async (q: string) => {
        if (!q.trim() || busy) return;
        setError(''); setText(''); setBusy(true);
        setList((l) => [...l, { id: -Date.now(), who: 'you', body: q }]);
        const r = await send<{ message: Msg }>('/hq/ask', { text: q, fresh: !begun.current });
        setBusy(false);
        if (r.data) { begun.current = true; setList((l) => [...l, r.data!.message]); } else { setError(r.error ?? ''); setText(q); }
    };
    const box = <form className="bg-white p-4 sm:p-5" onSubmit={(e) => { e.preventDefault(); ask(text); }}><div onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); ask(text); } }}><Area autoFocus label="Your question" rows={2} maxLength={1000} placeholder="Which leads need a call today?" value={text} onChange={(e) => setText(e.target.value)} /></div><div className="mt-3 flex flex-wrap items-center justify-between gap-3"><Button type="submit" busy={busy} disabled={!text.trim()}>Ask</Button><p className="text-sm text-muted">It can be wrong. Open the record before you act.</p></div></form>;
    return (
        <HqLayout title="Ask" lead="Find a record, get a summary or prepare a message. It sees only what you can open yourself, and it changes nothing without your yes." action={list.length > 0 && <ButtonLink kind="line" href="/hq/ask?new=1">Start again</ButtonLink>}>
            <div className="max-w-3xl">
                {!list.length && <><Brackets>{box}</Brackets><ul className="mt-6 flex flex-wrap gap-2.5">{ideas.map((i) => <li key={i}><button type="button" onClick={() => ask(i)} className="min-h-11 rounded-ctl border-[1.5px] border-field bg-white px-4 py-2 text-left font-medium hover:border-navy">{i}</button></li>)}</ul></>}
                <ol className="space-y-5" role="log" aria-live="polite" aria-label="What was said">{list.map((m) => m.who === 'you' ? <li key={m.id} className="ml-auto w-fit max-w-[85%] rounded-box bg-navy px-5 py-3 break-words whitespace-pre-line text-white"><span className="sr-only">You: </span>{m.body}</li> : <li key={m.id} className="panel overflow-hidden"><p className="p-5 break-words whitespace-pre-line"><span className="sr-only">Assistant: </span>{m.body}</p>
                    {m.task && <TaskCard t={m.task} />}{m.draft && <DraftCard d={m.draft} />}
                    {!!m.rows?.length && <ul className="divide-y divide-line border-t border-line" aria-label="Records used">{m.rows.map((r) => <li key={r.href + r.title}><Link href={r.href} className="group flex min-h-14 items-center gap-3 px-5 py-3 hover:bg-wash"><span className="min-w-0 flex-1"><b className="group-hover:underline">{r.title}</b><span className="block text-sm text-muted">{r.line}</span></span><ChevronRight size={19} className="shrink-0 text-muted" aria-hidden /></Link></li>)}</ul>}</li>)}</ol>
                {busy && <p className="mt-5 text-muted">Looking…</p>}
                {error && <p role="alert" className="mt-5 rounded-ctl bg-red-wash p-4 font-medium text-red">{error}</p>}
                {list.length > 0 && <div className="mt-6"><Brackets>{box}</Brackets></div>}
                <div ref={end} className="scroll-mb-6" />
                <p className="mt-6 text-sm text-muted">Talks are deleted after {keep} days. Only you can see yours.</p>
            </div>
        </HqLayout>
    );
}

const Part = ({ title, children }: { title: string; children: ReactNode }) => <div className="border-t border-line bg-blue-wash p-5"><h2 className="mb-3 text-lg">{title}</h2>{children}</div>;

function TaskCard({ t }: { t: Task }) {
    const f = useForm({ body: t.body, due_on: t.due_on });
    const [done, setDone] = useState(false);
    if (done) return <Part title="Task added"><p className="flex gap-2 text-green"><Check size={20} aria-hidden />It is on the lead of {t.name}.</p></Part>;
    return <Part title={`A task for ${t.name}`}><form className="space-y-4" onSubmit={(e) => { e.preventDefault(); f.post(`/hq/leads/${t.lead}/tasks`, { preserveScroll: true, preserveState: true, onSuccess: () => setDone(true) }); }}><div className="grid gap-4 sm:grid-cols-[1fr_170px]"><Field label="What" maxLength={300} value={f.data.body} onChange={(e) => f.setData('body', e.target.value)} error={f.errors.body} /><Field label="By" type="date" value={f.data.due_on} onChange={(e) => f.setData('due_on', e.target.value)} error={f.errors.due_on} /></div><Button small type="submit" busy={f.processing}>Yes, add it</Button></form></Part>;
}

function DraftCard({ d }: { d: Draft }) {
    const [text, setText] = useState(d.text);
    const [subject, setSubject] = useState(d.subject);
    const [copied, setCopied] = useState(false);
    const [noted, setNoted] = useState(false);
    const mail = d.channel === 'email';
    const href = mail ? `mailto:${d.to ?? ''}?subject=${encodeURIComponent(subject)}&body=${encodeURIComponent(text)}` : `https://wa.me/${(d.to ?? '').replace(/\D/g, '').replace(/^0/, '27')}?text=${encodeURIComponent(text)}`;
    const note = () => router.post(`/hq/leads/${d.lead}/log`, { kind: d.channel, body: mail ? `${subject}\n\n${text}` : text }, { preserveScroll: true, preserveState: true, onSuccess: () => setNoted(true) });
    return <Part title={`${mail ? 'An email' : 'A WhatsApp'} for ${d.name}`}><div className="space-y-4">{mail && <Field label="Subject" maxLength={120} value={subject} onChange={(e) => setSubject(e.target.value)} />}<Area label="Text" rows={9} maxLength={2000} value={text} onChange={(e) => { setText(e.target.value); setCopied(false); }} /><div className="flex flex-wrap gap-3">{d.to ? <a href={href} target={mail ? undefined : '_blank'} rel="noopener" className={cx('btn btn-line btn-sm')}>Open in {mail ? 'your mail program' : 'WhatsApp'}</a> : <p>There is no {mail ? 'email address' : 'phone number'} on this lead.</p>}<Button small kind="line" onClick={() => navigator.clipboard.writeText(text).then(() => setCopied(true))}><Copy size={16} aria-hidden />{copied ? 'Copied' : 'Copy'}</Button>{noted ? <span className="flex items-center gap-2 text-green"><Check size={19} aria-hidden />On their story</span> : <Button small kind="line" onClick={note}>I sent it, note it</Button>}</div></div></Part>;
}
