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

export type Sent<Answer> = { ok: true; answer: Answer } | { ok: false; errors: Record<string, string> };

/** For a form inside a dialog: gives back what is wrong with each field, in the server's own words. */
export async function sendForm<Answer>(address: string, body: Record<string, unknown>, method: 'POST' | 'PUT' | 'DELETE' = 'POST'): Promise<Sent<Answer>> {
    const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
    try {
        const answer = await fetch(address, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify(body) });
        if (answer.ok) return { ok: true, answer: (await answer.json()) as Answer };
        // The fields show again what is still wrong, after the page has the new answer.
        setTimeout(() => window.dispatchEvent(new Event('form-answer')), 60);
        if (answer.status === 422) return { ok: false, errors: Object.fromEntries(Object.entries(((await answer.json()) as { errors: Record<string, string[]> }).errors).map(([key, words]) => [key, words[0] ?? ''])) };
        // Too early, too late or done already: the server says it in words.
        if (answer.status === 409) return { ok: false, errors: { form: ((await answer.json().catch(() => ({}))) as { message?: string }).message || 'Something changed here. Please open the page again.' } };
        return { ok: false, errors: { form: answer.status === 429 ? 'That was too fast. Please wait a minute.' : 'That did not work. Please try again.' } };
    } catch {
        return { ok: false, errors: { form: 'You seem to be offline. Your words are still here.' } };
    }
}
