import { rand } from './shared';

export type Unit = 'money' | 'count' | 'percent' | 'hours' | 'score';
const plain = (v: number) => Math.round(v).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
export const show = (u: Unit, v: number | null) => v === null ? 'Nothing yet' : { money: () => (v < 0 ? `-${rand(-v)}` : rand(v)), count: () => plain(v), percent: () => `${Math.round(v)}%`, hours: () => `${v} ${v === 1 ? 'hour' : 'hours'}`, score: () => `${v.toFixed(1)} of 5` }[u]();

/** "R2,000 more than the 30 days before". No arrows or colours, because more is not always better. */
export function change(u: Unit, v: number | null, before: number | null, when: string): string {
    if (before === null || v === null) return `Nothing to compare with ${when}`;
    if (before === 0 && v !== 0 && u !== 'percent') return `There was nothing in ${when}`;
    const d = Math.round((v - before) * 10) / 10;
    if (d === 0) return `The same as ${when}`;
    const size = u === 'percent' ? `${Math.abs(Math.round(d))} points` : u === 'score' ? Math.abs(d).toFixed(1) : show(u, Math.abs(d));
    return `${size} ${d > 0 ? 'more' : 'less'} than ${when}`;
}
