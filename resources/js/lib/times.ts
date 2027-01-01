const zone = 'Africa/Johannesburg';
const key = new Intl.DateTimeFormat('en-CA', { timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit' });

/** Groups open times by South African day, in order. */
export function byDay(times: string[]): { day: string; times: string[] }[] {
    const out: { day: string; times: string[] }[] = [];
    for (const t of times) {
        const day = key.format(new Date(t));
        if (out[out.length - 1]?.day === day) out[out.length - 1].times.push(t);
        else out.push({ day, times: [t] });
    }
    return out;
}
export const clock = (iso: string, tz = zone) => new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', timeZone: tz }).format(new Date(iso));
export const longDay = (iso: string) => new Intl.DateTimeFormat('en-GB', { weekday: 'long', day: 'numeric', month: 'long', timeZone: zone }).format(new Date(iso));
export const shortDay = (iso: string) => { const f = (o: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat('en-GB', { ...o, timeZone: zone }).format(new Date(iso)); return { week: f({ weekday: 'short' }), date: f({ day: 'numeric' }), month: f({ month: 'short' }) }; };
/** The visitor's own time, but only when it differs from South African time. */
export function ownTime(iso: string, tz = Intl.DateTimeFormat().resolvedOptions().timeZone): string | null {
    const mine = clock(iso, tz);
    return mine === clock(iso) ? null : `${mine} your time`;
}
