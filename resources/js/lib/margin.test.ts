import { expect, test } from 'vitest';
import { million, priceEffect, salesStops } from './margin';

test('the example in the brief: R60 million at 8%', () => {
    const r = priceEffect(60_000_000, 8, 1);
    expect(r.profit).toBe(4_800_000);
    expect(r.gain).toBe(600_000);
    expect(r.rise).toBeCloseTo(12.5);
});
test('a thin margin gains most, and no profit never divides by zero', () => {
    expect(priceEffect(10_000_000, 2, 1).rise).toBeCloseTo(50);
    expect(priceEffect(10_000_000, 0, 1).rise).toBe(0);
});
test('rand is easy to read', () => {
    expect(million(600_000)).toBe('R600,000');
    expect(million(1_200_000)).toBe('R1.2 million');
    expect(million(100_000_000)).toBe('R100 million');
    expect(salesStops.every((s, i) => i === 0 || s > salesStops[i - 1])).toBe(true);
});
