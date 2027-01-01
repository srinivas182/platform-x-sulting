import { expect, test } from 'vitest';
import { type Q, visible } from './logic';

const q = (id: string, more: Partial<Q> = {}): Q => ({ id, type: 'choice', text: id, help: '', required: true, options: [], min: 0, max: 1, unit: '', sectors: [], showIf: { question: '', options: [] }, ...more });
const all = [q('a'), q('b', { showIf: { question: 'a', options: ['x'] } }), q('c', { showIf: { question: 'b', options: ['y'] } }), q('d', { sectors: ['construction'] })];

test('a question waits for the answer it depends on', () => {
    expect(visible(all, {}, '').map((x) => x.id)).toEqual(['a']);
    expect(visible(all, { a: 'x', b: 'y' }, '').map((x) => x.id)).toEqual(['a', 'b', 'c']);
});
test('changing an early answer hides everything that followed from it', () => {
    expect(visible(all, { a: 'z', b: 'y' }, '').map((x) => x.id)).toEqual(['a']);
});
test('sector questions show only to that sector', () => {
    expect(visible(all, {}, 'construction').map((x) => x.id)).toEqual(['a', 'd']);
});
