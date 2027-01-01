import { Button, cx, Field, Tick } from '@/components/ui';
import { type Msg, send } from '@/lib/chat';
import { useShared } from '@/lib/shared';
import { Link, usePage } from '@inertiajs/react';
import { ArrowUp, ThumbsDown, ThumbsUp, X } from 'lucide-react';
import { type FormEvent, useEffect, useRef, useState } from 'react';

const ideas = ['Which free check fits me?', 'How do you work?', 'What does it cost?'];

/** The panel a visitor opens. It loads only then, so the page itself stays light. */
export default function Assistant({ onClose }: { onClose: () => void }) {
    const { brand } = useShared();
    const { url } = usePage();
    const box = useRef<HTMLDialogElement>(null);
    const end = useRef<HTMLDivElement>(null);
    const input = useRef<HTMLTextAreaElement>(null);
    const [list, setList] = useState<Msg[]>([]);
    const [text, setText] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [form, setForm] = useState(false);
    const [handed, setHanded] = useState(false);
    const [book, setBook] = useState(false);
    useEffect(() => {
        box.current?.show();
        input.current?.focus();
        send<{ messages: Msg[]; handed: boolean; book: boolean }>('/chat').then((r) => { if (r.data) { setList(r.data.messages); setHanded(r.data.handed); setBook(r.data.book); } });
        const esc = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
        window.addEventListener('keydown', esc);
        return () => window.removeEventListener('keydown', esc);
    }, [onClose]);
    useEffect(() => { if (!form) end.current?.scrollIntoView({ block: 'end' }); }, [list, busy, form]);
    const ask = async (q: string) => {
        if (!q.trim() || busy) return;
        setError(''); setText(''); setForm(false);
        setList((l) => [...l, { id: -Date.now(), who: 'you', body: q }]);
        setBusy(true);
        const r = await send<{ message: Msg }>('/chat', { text: q, page: url.split(/[?#]/)[0] });
        setBusy(false);
        if (r.data) setList((l) => [...l, r.data!.message]); else { setError(r.error ?? ''); setText(q); }
        input.current?.focus();
    };
    const rate = (m: Msg, yes: boolean) => { setList((l) => l.map((x) => (x.id === m.id ? { ...x, helped: yes } : x))); send(`/chat/messages/${m.id}`, { yes }); if (!yes && !handed) setForm(true); };
    return (
        <dialog ref={box} aria-label="Assistant" className="fixed inset-0 z-50 m-0 flex h-dvh max-h-none w-full max-w-none flex-col overflow-hidden bg-white p-0 text-ink shadow-2xl sm:inset-auto sm:right-6 sm:bottom-6 sm:h-[min(640px,calc(100dvh-3rem))] sm:w-[410px] sm:rounded-box sm:border sm:border-line">
            <header className="on-dark flex items-center justify-between gap-3 bg-navy px-5 py-3 text-white"><div><p className="font-display text-lg font-semibold">Ask {brand.name}</p><p className="text-sm text-[#c9d4e6]">An assistant, not a person</p></div><button type="button" onClick={onClose} aria-label="Close" className="-mr-2 grid size-11 place-items-center"><X size={22} /></button></header>
            <div className="flex-1 overflow-y-auto px-5 py-4" role="log" aria-live="polite" tabIndex={0} aria-label="What was said">
                <p>Hello. What is worrying you in your business? I answer from this website only. Please do not share private details here.</p>
                {!list.length && <ul className="mt-4 space-y-2">{ideas.map((i) => <li key={i}><button type="button" onClick={() => ask(i)} className="min-h-11 rounded-ctl border-[1.5px] border-field px-4 py-2 text-left font-medium hover:border-navy">{i}</button></li>)}</ul>}
                <ol className="mt-4 space-y-4">{list.map((m, n) => m.who === 'you' ? <li key={m.id} className="ml-auto w-fit max-w-[85%] rounded-box bg-navy px-4 py-2.5 break-words whitespace-pre-line text-white"><span className="sr-only">You: </span>{m.body}</li> : <li key={m.id}><p className="break-words whitespace-pre-line"><span className="sr-only">Assistant: </span>{m.body}</p>
                    {!!m.sources?.length && <p className="mt-1.5 text-sm">From {m.sources.map((s, i) => <span key={s.href}>{i > 0 && ', '}<Link className="link" href={s.href}>{s.title}</Link></span>)}</p>}
                    {n === list.length - 1 && !form && <div className="mt-3 flex flex-wrap gap-2">{m.check && m.actions?.includes('check') && <Link className="btn btn-line btn-sm" href={m.check.href}>Take the {m.check.title}</Link>}{!m.check && m.actions?.includes('check') && <Link className="btn btn-line btn-sm" href="/checks">See the free checks</Link>}{m.actions?.includes('person') && !handed && <Button small onClick={() => setForm(true)}>Ask a person</Button>}{m.actions?.includes('book') && book && <Link className="btn btn-line btn-sm" href="/book">Book a free call</Link>}</div>}
                    {!!m.sources?.length && (m.helped == null ? <div className="mt-1 flex items-center text-sm text-muted">Did this help?<button type="button" aria-label="Yes, it helped" onClick={() => rate(m, true)} className="grid size-11 place-items-center hover:text-navy"><ThumbsUp size={17} /></button><button type="button" aria-label="No, it did not help" onClick={() => rate(m, false)} className="grid size-11 place-items-center hover:text-navy"><ThumbsDown size={17} /></button></div> : <p className="mt-1 text-sm text-muted">Thank you. We read this.</p>)}</li>)}</ol>
                {busy && <p className="mt-4 text-muted">Looking…</p>}
                {form && !handed && <Person list={list} back={() => setForm(false)} sent={(m) => { setList((l) => [...l, m]); setForm(false); setHanded(true); }} />}
                {error && <p role="alert" className="mt-4 rounded-ctl bg-red-wash p-3 font-medium text-red">{error}</p>}
                <div ref={end} />
            </div>
            {!form && <form className="border-t border-line p-3" onSubmit={(e) => { e.preventDefault(); ask(text); }}><div className="flex items-end gap-2"><textarea ref={input} aria-label="Your question" rows={2} maxLength={500} placeholder="Type your question" className="field resize-none" value={text} onChange={(e) => setText(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); ask(text); } }} /><button type="submit" aria-label="Send" disabled={busy || !text.trim()} className={cx('grid size-12 shrink-0 place-items-center rounded-ctl bg-gold text-navy disabled:opacity-50')}><ArrowUp size={22} /></button></div><div className="mt-1 flex items-center justify-between gap-3 px-1"><p className="text-sm text-muted">It can be wrong. Check what matters.</p>{!handed && <button type="button" className="link min-h-11 shrink-0 text-sm" onClick={() => setForm(true)}>Ask a person</button>}</div></form>}
        </dialog>
    );
}

/** What goes to a person is on the screen, word for word, before it goes. */
function Person({ list, back, sent }: { list: Msg[]; back: () => void; sent: (m: Msg) => void }) {
    const first = useRef<HTMLDivElement>(null);
    const [d, setD] = useState({ name: '', email: '', phone: '', message: list.filter((m) => m.who === 'you').slice(-3).map((m) => m.body).join('\n'), may_market: false, website: '' });
    const [e, setE] = useState<Record<string, string[]>>({});
    const [bad, setBad] = useState('');
    const [busy, setBusy] = useState(false);
    useEffect(() => { first.current?.querySelector('input')?.focus({ preventScroll: true }); first.current?.closest('form')?.scrollIntoView({ block: 'start' }); }, []);
    const go = async (x: FormEvent) => { x.preventDefault(); setBusy(true); setBad(''); const r = await send<{ message: Msg }>('/chat/person', d); setBusy(false); if (r.data) sent(r.data.message); else { setE(r.fields ?? {}); if (!r.fields) setBad(r.error ?? ''); } };
    const t = (k: 'name' | 'email' | 'phone') => ({ value: d[k], onChange: (x: { target: { value: string } }) => setD({ ...d, [k]: x.target.value }), error: e[k]?.[0] });
    return <form className="mt-5 space-y-3 border-t border-line pt-4" onSubmit={go}><h2 className="text-lg">Ask a person</h2><p className="text-muted">They read it and reply by email.</p><div ref={first}><Field label="Your name" required autoComplete="name" {...t('name')} /></div><Field label="Email" type="email" required autoComplete="email" {...t('email')} /><Field label="Phone" optional type="tel" autoComplete="tel" {...t('phone')} /><div><label htmlFor="chat-q" className="mb-1 block font-semibold">Your question</label><textarea id="chat-q" rows={3} maxLength={2000} className="field" value={d.message} onChange={(x) => setD({ ...d, message: x.target.value })} />{e.message && <p className="mt-1 text-sm font-medium text-red">{e.message[0]}</p>}</div><div className="absolute -left-[9999px]" aria-hidden><label>Leave this empty<input tabIndex={-1} autoComplete="off" value={d.website} onChange={(x) => setD({ ...d, website: x.target.value })} /></label></div><Tick checked={d.may_market} onChange={(x) => setD({ ...d, may_market: x.target.checked })}>Send me useful tips and news by email. I can stop at any time.</Tick>{bad && <p role="alert" className="font-medium text-red">{bad}</p>}<div className="flex gap-3"><Button type="submit" busy={busy}>Send this</Button><Button kind="line" onClick={back}>Back</Button></div></form>;
}
