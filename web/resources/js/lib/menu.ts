export type Item = { label: string; href: string; icon: string };

/** The menu in parts, so twenty lines read as five short lists. A page that is not named here goes under More, so nothing gets lost. */
const parts: [string, string[]][] = [
    ['', ['/admin', '/dashboard', '/admin/launch', '/admin/work', '/helper', '/tasks', '/workflows', '/messages', '/leads', '/admin/support', '/crm', '/share']],
    ['Homes', ['/search', '/saved', '/early', '/my-search', '/clients', '/my-visits', '/renting', '/sell', '/listings', '/inspections', '/offers', '/applications', '/sellers', '/boosts', '/publish', '/admin/listings', '/admin/offers', '/admin/sellers', '/admin/boosts', '/admin/feeds', '/admin/market', '/admin/regions']],
    ['People', ['/admin/people', '/admin/top-sharers', '/admin/groups', '/admin/ideas', '/admin/team', '/team', '/results', '/reports', '/profile']],
    ['Share and earn', ['/group', '/share/invite', '/network', '/network/tree', '/shares', '/top-sharers', '/my-assistant', '/moments', '/rewards', '/wallet']],
    ['Money', ['/admin/money', '/admin/packages', '/admin/adverts', '/admin/rewards', '/admin/ledger', '/admin/payouts', '/admin/reports', '/my-adverts', '/billing']],
    ['Website', ['/admin/pages', '/admin/help', '/admin/emails', '/admin/ai']],
    ['Platform', ['/admin/integrations', '/admin/schools', '/admin/modules', '/admin/health', '/admin/trials', '/admin/security', '/admin/backups', '/admin/activity', '/admin/design-guide']],
];

export function groupMenu(menu: Item[]): { title: string; items: Item[] }[] {
    const named = new Set(parts.flatMap(([, pages]) => pages));
    return [
        ...parts.map(([title, pages]) => ({ title, items: pages.flatMap((page) => menu.filter((item) => item.href === page)) })),
        { title: 'More', items: menu.filter((item) => !named.has(item.href)) },
    ].filter((part) => part.items.length > 0);
}

/** What each role opens most, for the four places at the bottom of a phone. */
const first: Record<string, string[]> = {
    admin: ['/admin', '/admin/work', '/admin/support', '/admin/people'],
    agent: ['/dashboard', '/leads', '/inspections', '/messages'],
    agency: ['/dashboard', '/leads', '/inspections', '/messages'],
    staff: ['/dashboard', '/leads', '/inspections', '/messages'],
    'property-manager': ['/dashboard', '/applications', '/inspections', '/messages'],
    'buyers-agent': ['/dashboard', '/clients', '/search', '/messages'],
    buyer: ['/dashboard', '/search', '/saved', '/my-visits'],
    seller: ['/dashboard', '/sell', '/offers', '/messages'],
    community: ['/dashboard', '/group', '/share', '/messages'],
    socialiser: ['/dashboard', '/share', '/shares', '/messages'],
    advertiser: ['/dashboard', '/my-adverts', '/leads', '/billing'],
};

export function tabsFor(role: string, menu: Item[]): Item[] {
    const chosen = (first[role] ?? []).flatMap((page) => menu.filter((item) => item.href === page));
    return [...chosen, ...menu.filter((item) => !chosen.includes(item))].slice(0, 4);
}
