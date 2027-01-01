import { expect, test } from 'vitest';
import { change, show } from './numbers';

test('numbers read well in every unit', () => {
    expect([show('money', -1234567), show('count', 1200), show('percent', 33.4), show('hours', 1), show('score', 4.25), show('money', null)]).toEqual(['-R1,234,567', '1,200', '33%', '1 hour', '4.3 of 5', 'Nothing yet']);
});
test('a change is said in words', () => {
    expect(change('money', 5000, 3000, 'last month')).toBe('R2,000 more than last month');
    expect(change('percent', 20, 50, 'last month')).toBe('30 points less than last month');
    expect(change('money', 5000, 0, 'last month')).toBe('There was nothing in last month');
    expect(change('count', 4, 4, 'last month')).toBe('The same as last month');
    expect(change('hours', null, 2, 'last month')).toBe('Nothing to compare with last month');
});
