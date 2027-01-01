import { expect, test } from 'vitest';
import { exact, money } from './shared';
import { sums } from './proposal';

test('discount comes off before VAT', () => {
    expect(sums([{ text: 'a', qty: 2, each: 25000 }], 10, 15)).toEqual({ subtotal: 50000, discount: 5000, vat: 6750, total: 51750 });
});
test('odd cents round once, like the server', () => {
    expect(sums([{ text: 'a', qty: 3, each: 33.33 }], 0, 15)).toEqual({ subtotal: 99.99, discount: 0, vat: 15, total: 114.99 });
});
test('money shows cents only when there are some', () => {
    expect([money(50000), money(99.5), exact(1234567.8), exact(-20)]).toEqual(['R50,000', 'R99.50', 'R1,234,567.80', '-R20.00']);
});
