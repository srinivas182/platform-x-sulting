import { expect, test } from 'vitest';
import { type Card, target, words } from './share';

const c: Card = { id: 3, name: 'n', headline: 'h', line: 'l', need: null, service: null, sector: null, campaign: null, url: 'https://x.test/s/abc/3', texts: { social: 'Look.', whatsapp: 'Hi: {link}', subject: 'A question', email: 'See {link}' }, images: { wide: '', post: '', story: '' } };

test('every channel carries its own link', () => {
    expect(words(c, 'wa', null).text).toBe('Hi: https://x.test/s/abc/3?v=wa');
    expect(words(c, 'x', null)).toEqual({ url: 'https://x.test/s/abc/3?v=x', subject: '', text: 'Look.' });
});
test('someone who may earn always says so', () => {
    expect(words(c, 'wa', 'I may earn.').text).toContain('I may earn.');
    expect(words(c, 'em', 'I may earn.').text).toContain('I may earn.');
    expect(words(c, 'li', 'I may earn.').text).toBe('Look. I may earn.');
});
test('addresses are safe to open', () => {
    expect(target(c, 'wa', null)).toBe('https://wa.me/?text=Hi%3A%20https%3A%2F%2Fx.test%2Fs%2Fabc%2F3%3Fv%3Dwa');
    expect(target(c, 'ig', null)).toBeNull();
});
