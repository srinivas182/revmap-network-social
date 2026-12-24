/** For buttons that need an answer on the page, without a new page. Null when it did not work. */
export async function postJson<Answer>(address: string, body: Record<string, unknown> = {}): Promise<Answer | null> {
    const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
    try {
        const answer = await fetch(address, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify(body) });
        return answer.ok ? ((await answer.json()) as Answer) : null;
    } catch {
        return null;
    }
}
