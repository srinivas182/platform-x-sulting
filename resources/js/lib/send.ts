/** Saves in the background without leaving the page. */
export async function send<T>(method: string, url: string, body: unknown): Promise<{ ok: boolean; status: number; data: T & { message?: string; errors?: Record<string, string[]> } }> {
    const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
    const r = await fetch(url, { method, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify(body) });
    return { ok: r.ok, status: r.status, data: await r.json().catch(() => ({})) };
}
