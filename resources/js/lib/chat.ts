export type Link = { title: string; href: string };
export type Row = { href: string; title: string; line: string };
export type Task = { lead: number; name: string; body: string; due_on: string };
export type Draft = { lead: number; name: string; channel: 'email' | 'whatsapp'; to: string | null; subject: string; text: string };
export type Msg = { id: number; who: 'you' | 'bot'; body: string; sure?: boolean; helped?: boolean | null; byClaude?: boolean; actions?: string[]; sources?: Link[]; check?: Link | null; rows?: Row[]; task?: Task | null; draft?: Draft | null };

/** Talks to our own server. Problems come back as a plain sentence. */
export async function send<T>(url: string, body?: object): Promise<{ data?: T; error?: string; fields?: Record<string, string[]> }> {
    const token = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.slice(11) ?? '');
    try {
        const r = await fetch(url, { method: body ? 'POST' : 'GET', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token, ...(body && { 'Content-Type': 'application/json' }) }, body: body && JSON.stringify(body) });
        const d = await r.json().catch(() => ({}));
        if (r.ok) return { data: d as T };
        if (r.status === 422) return { error: Object.values((d.errors ?? {}) as Record<string, string[]>)[0]?.[0] ?? 'Please check what you typed.', fields: d.errors };
        if (r.status === 419) return { error: 'The page was open for a long time. Reload it and try again.' };
        if (r.status === 429) return { error: typeof d.message === 'string' && !/too many/i.test(d.message) ? d.message : 'That was quick. Wait a minute, then try again.' };
        return { error: 'Something went wrong on our side. Please try again.' };
    } catch {
        return { error: 'There is no connection. Check your internet and try again.' };
    }
}
