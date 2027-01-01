export type Card = { code: string; name: string; href: string; question: string; summary: string; firstStep: string; problem: string; delivery: 'us' | 'partner' | 'joint'; price: string | null; live: boolean };
export type Problem = { id: string; label: string; question: string; services: Card[] };
export type Article = { title: string; href: string; summary: string; kind: string; kindId: string; author: string | null; date: string | null; sector: string | null; minutes: number };
export type CheckCard = { name: string; href: string; question: string; problem: string; count: number };
export type Sector = { name: string; href: string; summary: string };
export type Partner = { name: string; field: string; summary: string; website: string | null };
export type Choice = { code: string; name: string };
export type SiteData = { problems: Problem[]; sectors: Sector[]; partners: Partner[]; library: Article[]; checks: CheckCard[]; choices: Choice[] };
export type Meta = { title: string; description: string; url: string; image: string; index: boolean };
export type Block = { id: string; type: string; title: string; text?: string; button?: string; link?: string; note?: string; tool?: string; items?: { title: string; text: string }[] };

export const tint: Record<string, string> = { profit: 'var(--color-b-gold)', project: 'var(--color-b-red)', costs: 'var(--color-b-green)', funding: 'var(--color-b-blue)', people: 'var(--color-b-indigo)' };
export const madeBy = { us: 'Done by our own team', partner: 'Done by a qualified partner', joint: 'Done by our team with a specialist partner' };
