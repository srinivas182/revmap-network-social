/** Where a page of the website is in the app. Null when only the website has it. */
/* In sre://property/1 the first word is already the page; in https://site/property/1 it is the site. */
export function toApp(address: string): string | null {
    const path = address.replace(/^https?:\/\/[^/]*/i, '').replace(/^[a-z]+:\/\//i, '').replace(/^\/*/, '/');
    const [plain = '/', query] = path.split('?');
    const rules: [RegExp, (part: string) => string][] = [
        [/^\/property\/(?:[a-z0-9-]*-)?(\d+)$/, (id) => `/home/${id}`],
        [/^\/home\/(\d+)$/, (id) => `/home/${id}`],
        [/^\/messages\/(\d+)$/, (id) => `/talk/${id}`],
        [/^\/offers\/(\d+)$/, (id) => `/offer/${id}`],
        [/^\/leads\/(\d+)$/, (id) => `/lead/${id}`],
        [/^\/visit\/([A-Za-z0-9]{40})$/, (token) => `/visit/${token}`],
        [/^\/in\/([A-Za-z0-9]{10})$/, (code) => `/in/${code}`],
        [/^\/(messages|leads|saved|alerts|rewards|wallet|my-assistant|ideas|payout|share|group|sell|offers|early)$/, (name) => `/${name}`],
        [/^\/payout\/details$/, () => '/payout-details'],
        [/^\/wallet\/(20\d\d(?:-\d\d)?)$/, (key) => `/statement/${key}`],
        [/^\/call\/([A-Za-z0-9]{40})$/, (token) => `/booked/${token}`],
        [/^\/my-visits$/, () => '/visits'],
        [/^\/dashboard$/, () => '/today'],
    ];
    if (plain === '/search') return query ? `/?${query}` : '/';
    for (const [rule, go] of rules) { const found = rule.exec(plain); if (found) return go(found[1] ?? ''); }
    return null;
}

/** The code at the door of an open home, out of whatever the camera read. */
export const doorCode = (read: string): string | null => /\/in\/([A-Za-z0-9]{10})(?:[/?#]|$)/.exec(read)?.[1]?.toLowerCase() ?? null;
