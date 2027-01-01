import { Button, Field, Select, Tag, Tick } from '@/components/ui';
import HqLayout from '@/layouts/hq';
import { dayTime } from '@/lib/shared';
import { clock, longDay } from '@/lib/times';
import { Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';

type W = { from: string; to: string };
type Host = { active: boolean; hours: Record<string, W[]>; service_ids: number[]; sector_ids: number[]; languages: string[]; notice_hours: number; gap_minutes: number; most_a_day: number; away: W[]; meet_url: string };
type Opt = { id: number; name: string };
type Props = { person: { id: number; name: string; mine: boolean }; host: Host; calendar: { linked: boolean; read: string | null; problem: string | null; stale: boolean; busy: number }; next: string[]; languages: string[]; services: Opt[]; sectors: Opt[] };
const week = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
const halves = Array.from({ length: 33 }, (_, n) => `${String(6 + Math.floor(n / 2)).padStart(2, '0')}:${n % 2 ? '30' : '00'}`);

export default function MeetingTimes({ person, host, calendar, next, languages, services, sectors }: Props) {
    const f = useForm({ ...host, calendar_url: '', forget_calendar: false });
    const d = f.data;
    const e = f.errors as Record<string, string>;
    const day = (n: number) => d.hours[n] ?? [];
    const put = (n: number, w: W[]) => f.setData('hours', { ...d.hours, [n]: w });
    const toggle = (k: 'service_ids' | 'sector_ids', id: number, on: boolean) => f.setData(k, on ? [...d[k], id] : d[k].filter((x) => x !== id));
    const time = (label: string, v: string, set: (v: string) => void) => <select aria-label={label} value={v} onChange={(x) => set(x.target.value)} className="field w-[104px]!">{halves.map((h) => <option key={h}>{h}</option>)}</select>;
    return (
        <HqLayout title={person.mine ? 'My meeting times' : `Meeting times of ${person.name}`} lead={<><Link href="/hq/meetings" className="link">Meetings</Link>. South African public holidays are closed for you.</>}>
            <form className="grid items-start gap-6 xl:grid-cols-[1fr_350px]" onSubmit={(x) => { x.preventDefault(); f.put(`/hq/meeting-times/${person.id}`, { preserveScroll: true, onSuccess: () => { f.setData((v) => ({ ...v, calendar_url: '', forget_calendar: false })); f.setDefaults(); } }); }}>
                <div className="space-y-6">
                    <section className="panel p-5 sm:p-6"><h2 className="text-lg">Weekly times</h2>{e.hours && <p role="alert" className="mt-2 font-medium text-red">{e.hours}</p>}
                        <ul className="mt-3 divide-y divide-line">{week.map((name, i) => { const n = i + 1; const w = day(n); return (
                            <li key={name} className="grid gap-3 py-3 sm:grid-cols-[130px_1fr_auto] sm:items-start"><Tick checked={w.length > 0} onChange={(x) => put(n, x.target.checked ? [{ from: '09:00', to: '16:00' }] : [])}>{name}</Tick>
                                <div className="space-y-2">{w.length ? w.map((t, k) => <div key={k} className="flex items-center gap-2">{time(`${name} from, part ${k + 1}`, t.from, (v) => put(n, w.map((y, j) => (j === k ? { ...y, from: v } : y))))}<span>to</span>{time(`${name} until, part ${k + 1}`, t.to, (v) => put(n, w.map((y, j) => (j === k ? { ...y, to: v } : y))))}{w.length > 1 && <button type="button" aria-label={`Remove part ${k + 1} of ${name}`} onClick={() => put(n, w.filter((_, j) => j !== k))} className="grid size-11 place-items-center"><Trash2 size={18} /></button>}</div>) : <p className="py-2.5 text-muted">Closed</p>}</div>
                                {w.length > 0 && w.length < 4 && <button type="button" className="flex min-h-11 items-center gap-1.5 font-semibold text-blue" onClick={() => put(n, [...w, { from: '17:00', to: '18:00' }])}><Plus size={17} aria-hidden />Add a part<span className="sr-only"> to {name}</span></button>}</li>
                        ); })}</ul>
                    </section>
                    <section className="panel p-5 sm:p-6"><h2 className="text-lg">Your own calendar</h2><p className="mt-1 text-muted">Link Google Calendar or Outlook, and we hide the times you are busy. We read times only, never titles or guests. Google can take some hours to pass on a change.</p>
                        {calendar.linked && !d.forget_calendar && <div className="mt-4 flex flex-wrap items-center gap-3">{calendar.stale ? <Tag tone="bad">Not working</Tag> : <Tag tone="good">Linked</Tag>}<span>{calendar.problem ?? (calendar.read && `Read ${dayTime(calendar.read)}. ${calendar.busy} busy ${calendar.busy === 1 ? 'time' : 'times'} found.`)}</span><button type="button" className="min-h-11 font-semibold text-red underline underline-offset-3" onClick={() => f.setData('forget_calendar', true)}>Remove the link</button></div>}
                        {d.forget_calendar && <p className="mt-4">The link is removed when you save. <button type="button" className="link min-h-10" onClick={() => f.setData('forget_calendar', false)}>Keep it</button></p>}
                        <div className="mt-4"><Field label={calendar.linked ? 'Replace the private link' : 'Private calendar link'} optional type="url" autoComplete="off" placeholder="https://calendar.google.com/calendar/ical/…" value={d.calendar_url} onChange={(x) => f.setData('calendar_url', x.target.value)} error={e.calendar_url} help="Google: Settings, your calendar, Secret address in iCal format. Outlook: Settings, Shared calendars, Publish a calendar, ICS." /></div>
                    </section>
                    <section className="panel p-5 sm:p-6"><h2 className="text-lg">Days away</h2><div className="mt-3 space-y-3">{d.away.map((a, n) => { const set = (p: Partial<W>) => f.setData('away', d.away.map((y, j) => (j === n ? { ...y, ...p } : y))); return <div key={n} className="flex flex-wrap items-end gap-3"><Field label="First day" type="date" value={a.from} onChange={(x) => set({ from: x.target.value, to: a.to < x.target.value ? x.target.value : a.to })} error={e[`away.${n}.from`]} /><Field label="Last day" type="date" value={a.to} onChange={(x) => set({ to: x.target.value })} error={e[`away.${n}.to`]} /><button type="button" aria-label={`Remove days away ${n + 1}`} onClick={() => f.setData('away', d.away.filter((_, j) => j !== n))} className="grid size-11 place-items-center"><Trash2 size={18} /></button></div>; })}</div><Button small kind="line" className="mt-3" onClick={() => f.setData('away', [...d.away, { from: '', to: '' }])}>Add days away</Button></section>
                    <section className="panel p-5 sm:p-6"><h2 className="text-lg">Which clients suit you?</h2>
                        <div className="mt-4 grid gap-6 md:grid-cols-3">
                            <fieldset><legend className="font-semibold">Languages</legend>{e.languages && <p className="font-medium text-red">{e.languages}</p>}{languages.map((l) => <Tick key={l} checked={d.languages.includes(l)} onChange={(x) => f.setData('languages', x.target.checked ? [...d.languages, l] : d.languages.filter((y) => y !== l))}>{l}</Tick>)}</fieldset>
                            {([['Services', 'service_ids', services], ['Sectors', 'sector_ids', sectors]] as const).map(([l, k, list]) => <fieldset key={k}><legend className="font-semibold">{l}</legend><p className="text-sm text-muted">Tick none for all.</p>{list.map((o) => <Tick key={o.id} checked={d[k].includes(o.id)} onChange={(x) => toggle(k, o.id, x.target.checked)}>{o.name}</Tick>)}</fieldset>)}
                        </div>
                    </section>
                </div>
                <div className="space-y-6 xl:sticky xl:top-6">
                    <section className="panel p-5 sm:p-6"><h2 className="text-lg">{host.active ? 'People can book you' : 'Nobody can book you yet'}</h2><Tick checked={d.active} onChange={(x) => f.setData('active', x.target.checked)}>Open for bookings on the website</Tick><Button type="submit" busy={f.processing} disabled={!f.isDirty} className="mt-3 w-full">{f.isDirty ? 'Save' : 'Saved'}</Button>
                        {next.length > 0 && <div className="mt-5 border-t border-line pt-4"><h3 className="text-base">Next open times</h3><ul className="mt-2">{next.map((t) => <li key={t}>{longDay(t)}, {clock(t)}</li>)}</ul></div>}</section>
                    <section className="panel space-y-5 p-5 sm:p-6"><h2 className="text-lg">Your limits</h2>
                        <Select label="Shortest notice" value={d.notice_hours} onChange={(x) => f.setData('notice_hours', Number(x.target.value))}>{[[2, '2 hours'], [4, '4 hours'], [24, '1 day'], [48, '2 days'], [72, '3 days'], [168, '1 week']].map(([v, l]) => <option key={v} value={v}>{l}</option>)}</Select>
                        <Select label="Break between calls" value={d.gap_minutes} onChange={(x) => f.setData('gap_minutes', Number(x.target.value))}>{[0, 15, 30, 60].map((v) => <option key={v} value={v}>{v ? `${v} minutes` : 'None'}</option>)}</Select>
                        <Field label="Most calls in a day" type="number" min={1} max={16} value={d.most_a_day} onChange={(x) => f.setData('most_a_day', Number(x.target.value))} error={e.most_a_day} />
                        <Field label="Your video link" optional type="url" placeholder="https://meet.google.com/…" help="Without one, you take phone calls only." value={d.meet_url} onChange={(x) => f.setData('meet_url', x.target.value)} error={e.meet_url} /></section>
                </div>
                {f.isDirty && <div className="sticky bottom-3 z-20 rounded-box border border-line bg-white p-3 shadow-lg xl:hidden"><Button type="submit" busy={f.processing} className="w-full">Save my times</Button></div>}
            </form>
        </HqLayout>
    );
}
