export const stateTone = { draft: 'plain', issued: 'info', part: 'warn', paid: 'good', overdue: 'bad', cancelled: 'plain', refunded: 'plain' } as const;
export type State = keyof typeof stateTone;
/** Keeps only digits and one decimal point while someone types an amount. */
export const amount = (v: string) => v.replace(/[^\d.]/g, '');
export const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Johannesburg' }).format(new Date());
