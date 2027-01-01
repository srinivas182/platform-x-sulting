import { cx } from '@/components/ui';
import { byDay, clock, longDay, ownTime, shortDay } from '@/lib/times';
import { useEffect, useState } from 'react';

/** Only days with open times are shown, so nobody clicks through an empty calendar. */
export function TimePicker({ times, value, onPick }: { times: string[]; value: string; onPick: (t: string) => void }) {
    const days = byDay(times);
    const [day, setDay] = useState('');
    const [away, setAway] = useState(false);
    useEffect(() => { setAway(ownTime(new Date().toISOString()) !== null); }, []);
    const now = days.find((d) => d.day === day) ?? days[0];
    if (!now) return <p className="rounded-box bg-wash p-5">No open times in the next three weeks. Try another way to meet or another language.</p>;
    return (
        <div>
            <div role="group" aria-label="Day" className="-mx-1 flex gap-2 overflow-x-auto px-1 pt-1 pb-3">{days.map((d) => { const s = shortDay(d.times[0]); const on = d.day === now.day; return <button key={d.day} type="button" aria-pressed={on} aria-label={longDay(d.times[0])} onClick={() => { setDay(d.day); onPick(''); }} className={cx('min-w-[74px] shrink-0 rounded-ctl border-[1.5px] px-2 py-2.5 text-center leading-tight', on ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}><span className="block text-sm">{s.week}</span><b className="font-display text-xl font-semibold">{s.date}</b><span className="block text-sm">{s.month}</span></button>; })}</div>
            <p className="mt-3 font-semibold">{longDay(now.times[0])}</p>
            <p className="mb-3 text-sm text-muted">South African time{away && ', with your own time under it'}</p>
            <div role="group" aria-label={`Times on ${longDay(now.times[0])}`} className="grid grid-cols-3 gap-2 sm:grid-cols-4">{now.times.map((t) => { const mine = away ? ownTime(t) : null; return <button key={t} type="button" aria-pressed={value === t} onClick={() => onPick(t)} className={cx('min-h-12 rounded-ctl border-[1.5px] px-2 py-2 font-semibold', value === t ? 'border-navy bg-navy text-white' : 'border-field bg-white hover:border-navy')}>{clock(t)}{mine && <span className="block text-sm font-normal">{mine.slice(0, 5)}<span className="sr-only"> your time</span></span>}</button>; })}</div>
        </div>
    );
}
