export type Texts = { social: string; whatsapp: string; subject: string; email: string };
export type Card = { id: number; name: string; headline: string; line: string; need: string | null; service: string | null; sector: string | null; campaign: string | null; url: string; texts: Texts; images: { wide: string; post: string; story: string } };
export type MyLink = { url: string; code: string; showName: boolean; name: string | null; disclosure: string | null; paused: boolean; opens: number };
export type Channel = 'wa' | 'li' | 'fb' | 'x' | 'ig' | 'em';
export const channels: [Channel, string][] = [['wa', 'WhatsApp'], ['li', 'LinkedIn'], ['fb', 'Facebook'], ['x', 'X'], ['ig', 'Instagram'], ['em', 'Email']];

/** The approved words with this person's link and, when they may earn, one honest sentence. */
export function words(c: Card, ch: Channel | 'link', disclosure: string | null): { url: string; text: string; subject: string } {
    const url = `${c.url}?v=${ch}`;
    const own = disclosure ? `\n\n${disclosure}` : '';
    if (ch === 'wa') return { url, subject: '', text: c.texts.whatsapp.replaceAll('{link}', url) + own };
    if (ch === 'em') return { url, subject: c.texts.subject, text: c.texts.email.replaceAll('{link}', url) + own };
    return { url, subject: '', text: c.texts.social.replaceAll('{link}', url) + (disclosure ? ` ${disclosure}` : '') };
}

/** Where each button goes. Instagram has no address for this, so the person adds the picture there. */
export function target(c: Card, ch: Channel, disclosure: string | null): string | null {
    const w = words(c, ch, disclosure);
    const e = encodeURIComponent;
    return { wa: `https://wa.me/?text=${e(w.text)}`, li: `https://www.linkedin.com/sharing/share-offsite/?url=${e(w.url)}`, fb: `https://www.facebook.com/sharer/sharer.php?u=${e(w.url)}`, x: `https://x.com/intent/post?text=${e(w.text)}&url=${e(w.url)}`, ig: null, em: `mailto:?subject=${e(w.subject)}&body=${e(w.text)}` }[ch];
}
/** LinkedIn and Facebook take only the link, so the words are copied for pasting. */
export const pastes = (ch: Channel) => ch === 'li' || ch === 'fb' || ch === 'ig';
