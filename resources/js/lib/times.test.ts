import { expect, test } from 'vitest';
import { byDay, clock, longDay, ownTime } from './times';

test('times belong to the South African day, not the UTC day', () => {
    expect(byDay(['2027-01-11T21:30:00Z', '2027-01-11T22:30:00Z']).map((d) => d.day)).toEqual(['2027-01-11', '2027-01-12']);
});
test('times read in South African time', () => {
    expect(clock('2027-01-11T07:00:00Z')).toBe('09:00');
    expect(longDay('2027-01-11T07:00:00Z')).toBe('Monday 11 January');
});
test('a visitor elsewhere also sees their own time, and a local one does not', () => {
    expect(ownTime('2027-01-11T07:00:00Z', 'Asia/Calcutta')).toBe('12:30 your time');
    expect(ownTime('2027-01-11T07:00:00Z', 'Africa/Johannesburg')).toBeNull();
});
