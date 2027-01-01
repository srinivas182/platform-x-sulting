export type Line = { text: string; qty: number; each: number; cost?: boolean };
export type Stage = { label: string; percent: number; when: 'accept' | 'later' | 'date' | 'monthly'; on: string | null; months: number };
export type Content = { summary: string; scope: string[]; exclusions: string[]; assumptions: string[]; timeline: { title: string; text: string }[]; lines: Line[]; stages: Stage[] };
export type Sums = { subtotal: number; discount: number; vat: number; total: number };

/** The same sum as the server, in cents, so the screen and the invoice always agree. */
export function sums(lines: Line[], discount: number, vatRate: number): Sums {
    const c = lines.reduce((a, l) => a + l.qty * Math.round(l.each * 100), 0);
    const off = Math.round((c * discount) / 100);
    const vat = Math.round(((c - off) * vatRate) / 100);
    return { subtotal: c / 100, discount: off / 100, vat: vat / 100, total: (c - off + vat) / 100 };
}
export const whenText = (s: Stage, day: (d: string) => string) => ({ accept: 'When you accept', later: 'When we reach this point', date: s.on ? `On ${day(s.on)}` : '', monthly: `Over ${s.months} months` })[s.when];
