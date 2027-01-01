import { cx, Tag } from '@/components/ui';
import { day, dayTime } from '@/lib/shared';
import { Banknote, BriefcaseBusiness, CalendarDays, Check, CircleDot, ClipboardCheck, FileSignature, FileText, Mail, MessageCircle, Mic, Pencil, Phone, Users, Send } from 'lucide-react';

export type Heat = 'hot' | 'warm' | 'cool';
export type Lead = { id: number; reference: string; name: string; company: string | null; public: boolean; service: string | null; stage: string; value: number | null; owner: string | null; score: number; heat: Heat; days: number; stuck: boolean; replied: boolean; next: { id: number; body: string; due: string | null; late: boolean } | null; hasCall: boolean };
export type Entry = { id: string; kind: string; title: string; body: string; who: string | null; when: string; link: { href: string; label: string } | null; lead: string | null };
export type Opt = { id: number; name: string };

const heat = { hot: ['Hot', 'bad'], warm: ['Warm', 'warn'], cool: ['Cool', 'plain'] } as const;
export const Score = ({ score, h }: { score: number; h: Heat }) => <Tag tone={heat[h][1]}>{heat[h][0]}, {score}</Tag>;
export const heatOf = (s: number): Heat => (s >= 60 ? 'hot' : s >= 35 ? 'warm' : 'cool');
export const initials = (n: string) => n.split(/\s+/).map((x) => x[0]).slice(0, 2).join('').toUpperCase();
export const inDays = (n: number) => { const d = new Date(Date.now() + n * 864e5); return new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Johannesburg' }).format(d); };

const icons: Record<string, typeof Mail> = { enquiry: Mail, check: ClipboardCheck, call_booked: CalendarDays, call: Phone, email: Mail, whatsapp: MessageCircle, met: Users, note: Pencil, task: Check, file: FileText, stage: CircleDot, change: CircleDot, voice: Mic, proposal: FileSignature, invoice: FileText, payment: Banknote, engagement: BriefcaseBusiness, sent: Send, reply: MessageCircle };
export function Timeline({ items }: { items: Entry[] }) {
    if (!items.length) return <p className="text-muted">Nothing has happened yet.</p>;
    return (
        <ol className="relative">{items.map((t, n) => {
            const Icon = icons[t.kind] ?? CircleDot;
            const quiet = t.kind === 'stage' || t.kind === 'change';
            return (
                <li key={t.id} className="relative flex gap-4 pb-6">
                    {n < items.length - 1 && <span className="absolute top-9 bottom-0 left-[17px] w-px bg-line" aria-hidden />}
                    <span className={cx('grid size-9 shrink-0 place-items-center rounded-full', quiet ? 'bg-wash text-muted' : 'bg-blue-wash text-blue')} aria-hidden><Icon size={17} /></span>
                    <div className="min-w-0 flex-1 pt-1"><p className={cx(quiet ? 'text-muted' : 'font-semibold text-navy')}>{t.title}{quiet && `. ${t.body}`}</p>{!quiet && <p className="break-words whitespace-pre-line">{t.link && t.kind === 'file' ? null : t.body}</p>}{t.link && <a className="link" href={t.link.href} target={t.link.href.startsWith('/results') ? '_blank' : undefined} rel="noopener">{t.link.label}</a>}<p className="mt-0.5 text-sm text-muted">{t.who && `${t.who}, `}{dayTime(t.when)}{t.lead && `, ${t.lead}`}</p></div>
                </li>
            );
        })}</ol>
    );
}

export const dueText = (d: string | null, late: boolean) => (d ? (late ? `Late since ${day(d)}` : d === inDays(0) ? 'Today' : `By ${day(d)}`) : '');
