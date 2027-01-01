import { Button, cx, Dialog, Empty } from '@/components/ui';
import { type Card, type Channel, channels, type MyLink, pastes, target, words } from '@/lib/share';
import { Check, Copy, Download, Mail, MessageCircle, Share2 } from 'lucide-react';
import { useEffect, useState } from 'react';

const problems: Record<string, string> = { profit: 'Grow profit', project: 'Fix a project', costs: 'Cut costs', funding: 'Get funded', people: 'Strengthen the business' };

/** All live cards. Tap one, then tap where to send it. */
export function Cards({ cards, link }: { cards: Card[]; link: MyLink }) {
    const [need, setNeed] = useState('');
    const [open, setOpen] = useState<number | null>(null);
    const groups = [...new Set(cards.map((c) => (c.need ? problems[c.need] : c.sector ?? c.campaign ?? 'For everyone')))];
    const of = (c: Card) => (c.need ? problems[c.need] : c.sector ?? c.campaign ?? 'For everyone');
    const c = cards.find((x) => x.id === open);
    if (!cards.length) return <Empty title="No cards are live yet">Cards appear here once they are approved and their service is open. Your own link already works.</Empty>;
    return (
        <>
            {groups.length > 1 && <div role="group" aria-label="Choose a problem" className="mb-5 flex flex-wrap gap-2">{['', ...groups].map((g) => <button key={g} type="button" aria-pressed={need === g} onClick={() => setNeed(g)} className={cx('min-h-11 rounded-ctl border-[1.5px] px-4 font-medium', need === g ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}>{g || 'All'}</button>)}</div>}
            <ul className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">{cards.filter((x) => !need || of(x) === need).map((x) => <li key={x.id}><button type="button" onClick={() => setOpen(x.id)} className="group block w-full overflow-hidden rounded-box border border-line bg-white text-left hover:border-navy"><img src={x.images.wide} alt="" width={1200} height={630} loading="lazy" className="block aspect-[1200/630] w-full" /><span className="block p-4"><b className="text-navy group-hover:underline">{x.headline}</b><span className="mt-0.5 block text-sm text-muted">{of(x)}</span></span></button></li>)}</ul>
            <Dialog open={!!c} onClose={() => setOpen(null)} title="Share this card" wide>{c && <SendCard key={c.id} c={c} link={link} />}</Dialog>
        </>
    );
}

export function SendCard({ c, link }: { c: Card; link: MyLink }) {
    const [said, setSaid] = useState('');
    const [size, setSize] = useState<'post' | 'story' | 'wide'>('post');
    const [phone, setPhone] = useState(false);
    const [insta, setInsta] = useState(false);
    useEffect(() => { setPhone(typeof navigator.share === 'function'); }, []);
    const copy = async (t: string, done: string) => { try { await navigator.clipboard.writeText(t); setSaid(done); } catch { setSaid('Copying did not work. Select the text below and copy it.'); } };
    const go = (ch: Channel) => { if (pastes(ch)) void copy(words(c, ch, link.disclosure).text, 'The words are copied. Paste them into your post.'); if (ch === 'ig') setInsta(true); };
    const menu = async () => {
        const w = words(c, 'link', link.disclosure);
        try {
            const blob = await (await fetch(c.images.post)).blob();
            const file = new File([blob], 'card.png', { type: 'image/png' });
            const all = { text: `${w.text}\n${w.url}`, files: [file] };
            await navigator.share(navigator.canShare?.(all) ? all : { text: w.text, url: w.url });
        } catch { /* closed by the person */ }
    };
    const plain = words(c, 'link', link.disclosure);
    return (
        <div className="grid gap-6 sm:grid-cols-[240px_1fr]">
            <div><img src={c.images[size]} alt={`${c.headline}. ${c.line}`} className="mx-auto max-h-[300px] rounded-ctl border border-line sm:max-h-none sm:w-full" /><div role="group" aria-label="Picture shape" className="mt-3 flex justify-center gap-1.5">{([['post', 'Post'], ['story', 'Story'], ['wide', 'Wide']] as const).map(([k, l]) => <button key={k} type="button" aria-pressed={size === k} onClick={() => setSize(k)} className={cx('min-h-11 rounded-ctl px-3 font-medium', size === k ? 'bg-navy text-white' : 'hover:bg-wash')}>{l}</button>)}</div></div>
            <div className="min-w-0">
                {phone && <Button className="mb-4 w-full" onClick={menu}><Share2 size={19} aria-hidden />Share from my phone</Button>}
                <ul className="grid grid-cols-2 gap-2.5">{channels.map(([ch, l]) => { const to = target(c, ch, link.disclosure); const inner = <>{ch === 'wa' && <MessageCircle size={18} aria-hidden />}{ch === 'em' && <Mail size={18} aria-hidden />}{l}</>; const k = cx('btn w-full', !phone && ch === 'wa' ? 'btn-main' : 'btn-line'); return <li key={ch}>{to ? <a href={to} target={ch === 'em' ? undefined : '_blank'} rel="noopener" onClick={() => go(ch)} className={k}>{inner}</a> : <button type="button" onClick={() => go(ch)} className={k}>{inner}</button>}</li>; })}</ul>
                <p role="status" className={cx('mt-3 flex min-h-6 items-start gap-2', said.startsWith('Copying') ? 'text-red' : 'text-green')}>{said && <><Check size={19} className="mt-0.5 shrink-0" aria-hidden />{said}</>}</p>
                {insta && <p className="mb-3 rounded-ctl bg-wash p-3">Instagram does not open from here. Download the picture, add it in Instagram, and paste the words. The code on the picture is your link.</p>}
                <div className="flex flex-wrap gap-2.5"><a className="btn btn-line btn-sm" href={c.images[size]} download={`card-${size}.png`}><Download size={17} aria-hidden />Download</a><Button small kind="line" onClick={() => copy(plain.url, 'Link copied.')}><Copy size={17} aria-hidden />Copy link</Button><Button small kind="line" onClick={() => copy(`${plain.text}\n${plain.url}`, 'Words copied.')}><Copy size={17} aria-hidden />Copy words</Button></div>
                <p className="mt-4 rounded-ctl bg-wash p-3 text-sm break-words whitespace-pre-line">{plain.text}{'\n'}<span className="text-muted">{plain.url}</span></p>
                {link.disclosure && <p className="mt-2 text-sm text-muted">Please keep the last sentence. People have a right to know.</p>}
            </div>
        </div>
    );
}
