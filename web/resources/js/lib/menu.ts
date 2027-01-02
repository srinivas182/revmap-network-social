export type Item = { label: string; href: string; icon: string };

/** Other words that someone types for a page. */
const alsoCalled: Record<string, string> = {
    '/admin/work': 'approve approval waiting queue jobs', '/admin/approvals': 'approve new member agency agent licence check abn verify', '/admin/people': 'users members agents accounts', '/admin/agencies': 'agency abn owner office real estate filter', '/admin/listings': 'homes properties', '/admin/stays': 'holiday host',
    '/admin/stays/prices': 'holiday fee week', '/admin/modules': 'settings features on off', '/admin/payouts': 'bank withdraw', '/admin/money': 'billing revenue', '/admin/support': 'tickets chat questions', '/admin/emails': 'templates', '/admin/team': 'staff rights',
};

export const fits = (item: Item, words: string) => words.toLowerCase().split(/\s+/).filter(Boolean).every((word) => `${item.label} ${alsoCalled[item.href] ?? ''}`.toLowerCase().includes(word));

/** What a role opens every day. It stands on top, without a title. */
const daily: Record<string, string[]> = {
    admin: ['/admin', '/admin/work', '/tasks', '/admin/support'],
    agent: ['/dashboard', '/enquiries', '/contacts', '/listings', '/inspections', '/messages', '/mail', '/tasks'],
    agency: ['/dashboard', '/enquiries', '/leads', '/contacts', '/listings', '/inspections', '/messages', '/mail', '/tasks'],
    staff: ['/dashboard', '/enquiries', '/leads', '/contacts', '/listings', '/inspections', '/messages', '/mail', '/tasks'],
    'property-manager': ['/dashboard', '/applications', '/enquiries', '/leads', '/contacts', '/listings', '/inspections', '/messages', '/mail', '/tasks'],
    'buyers-agent': ['/dashboard', '/clients', '/enquiries', '/leads', '/contacts', '/search', '/messages', '/mail', '/tasks'],
    buyer: ['/dashboard', '/search', '/saved', '/my-homes', '/enquiries/chats', '/my-visits', '/messages', '/mail', '/contacts', '/tasks'],
    seller: ['/dashboard', '/property-card', '/sell', '/billing', '/offers', '/enquiries', '/inspections', '/messages', '/mail', '/contacts', '/tasks'],
    community: ['/dashboard', '/group', '/share', '/messages', '/mail', '/contacts', '/tasks'],
    socialiser: ['/dashboard', '/share', '/shares', '/wallet', '/rewards', '/enquiries/chats', '/messages', '/mail', '/contacts', '/tasks'],
    guest: ['/trips', '/messages'],
    host: ['/host', '/host/guests', '/host/questions', '/host/calendar', '/host/numbers', '/host/fees', '/messages', '/mail', '/contacts', '/tasks'],
    advertiser: ['/dashboard', '/my-adverts', '/enquiries', '/leads', '/contacts', '/messages', '/mail', '/tasks'],
};

/** The rest, by what someone wants to do. The same page is under the same title for every role. One that is not named goes under More, so nothing gets lost. */
const parts: [string, string[]][] = [
    ['Properties', ['/my-homes', '/property-card', '/listings', '/pulse', '/inspections', '/video', '/offers', '/applications', '/sellers', '/publish', '/publish/cost', '/sell', '/search', '/saved', '/early', '/my-search', '/clients', '/my-visits', '/renting', '/admin/listings', '/admin/stays', '/admin/sellers', '/admin/offers', '/admin/boosts']],
    ['Leads', ['/leads', '/refer', ...['buyer', 'seller', 'investor', 'tenant'].flatMap((one) => [`/refer?kind=${one}`, `/admin/referrals?kind=${one}`]), '/refer/value']],
    ['People', ['/admin/approvals', '/admin/agencies', '/admin/people', '/admin/network', '/admin/modules?only=people', '/admin/groups', '/admin/rooms', '/admin/reviews', '/admin/top-sharers', '/admin/regions', '/admin/team']],
    ['Share and earn', ['/group', '/rooms', '/share', '/network', '/share/invite', '/network/tree', '/shares', '/social', '/wallet', '/rewards', '/moments', '/top-sharers']],
    ['Marketing and promotion', ['/boosts', '/offers/campaigns', '/share/canva']],
    ['Money', ['/admin/money', '/admin/rewards', '/engagement', '/admin/adverts', '/admin/adverts/banners', '/admin/ledger', '/admin/payouts', '/admin/reports']],
    ['Revenue settings', ['/admin/lead-values', '/admin/seller-bonus', '/admin/tenant-bonus', '/admin/packages?show=homes', '/admin/subscriptions', '/admin/packages/plan/early', '/admin/stays/prices', '/admin/rewards/rules', '/admin/packages?show=adverts', '/admin/packages?show=offers', '/admin/packages?show=seen', '/admin/packages?show=credits']],
    ['Invoices', ['/admin/invoices', '/admin/invoices?kind=subscription', '/admin/invoices?kind=property', '/admin/invoices?kind=seller', '/admin/invoices?kind=early', '/admin/invoices?kind=stay']],
    ['My business', ['/team', '/reviews', '/my-adverts', '/results', '/reports', '/subscription', '/billing', '/billing?show=early', '/billing?show=subscription', '/crm']],
    ['AI and automation', ['/campaigns', '/workflows', '/helper', '/my-assistant', '/admin/ai', '/ai-credits']],
    ['Website and emails', ['/admin/pages', '/admin/enquiry-types', '/admin/help', '/admin/mail-reports', '/admin/emails', '/admin/ideas']],
    ['Data and connections', ['/admin/integrations', '/admin/feeds', '/admin/addresses', '/admin/schools', '/admin/market', '/admin/assessments', '/admin/duty']],
    ['Platform', ['/admin/launch', '/admin/modules', '/admin/health', '/admin/trials', '/admin/security', '/admin/backups', '/admin/activity', '/admin/design-guide']],
    ['My account', ['/profile', '/account/security', '/reviews', '/calculators', '/ideas', '/help']],
];

export function groupMenu(role: string, menu: Item[]): { title: string; items: Item[] }[] {
    const top = daily[role] ?? ['/dashboard', '/messages', '/mail', '/tasks'];
    const rest = menu.filter((item) => !top.includes(item.href));
    // The number of someone's own check is in its address.
    const isOwn = (item: Item, page: string) => item.href === page || (page === '/profile' && item.href.startsWith('/checks/'));
    // For an agent, reviews are business. For everyone else they are something they wrote.
    const isBusiness = ['agent', 'agency', 'staff', 'property-manager', 'buyers-agent'].includes(role);
    const named = parts.map(([title, pages]) => ({ title, items: pages.filter((page) => page !== '/reviews' || (title === 'My business') === isBusiness).flatMap((page) => rest.filter((item) => isOwn(item, page))) }));
    const found = new Set(named.flatMap((part) => part.items));
    return [{ title: '', items: top.flatMap((page) => menu.filter((item) => item.href === page)) }, ...named, { title: 'More', items: rest.filter((item) => !found.has(item)) }].filter((part) => part.items.length > 0);
}

/** What each role opens most, for the four places at the bottom of a phone. */
const first: Record<string, string[]> = {
    admin: ['/admin', '/admin/work', '/admin/support', '/admin/people'],
    agent: ['/dashboard', '/enquiries', '/inspections', '/messages'],
    agency: ['/dashboard', '/enquiries', '/inspections', '/messages'],
    staff: ['/dashboard', '/enquiries', '/inspections', '/messages'],
    'property-manager': ['/dashboard', '/applications', '/inspections', '/messages'],
    'buyers-agent': ['/dashboard', '/clients', '/search', '/messages'],
    buyer: ['/dashboard', '/search', '/my-homes', '/saved'],
    seller: ['/dashboard', '/sell', '/offers', '/messages'],
    community: ['/dashboard', '/group', '/share', '/messages'],
    socialiser: ['/dashboard', '/share', '/shares', '/messages'],
    guest: ['/trips', '/messages', '/profile', '/help'],
    host: ['/host', '/host/guests', '/host/calendar', '/messages'],
    advertiser: ['/dashboard', '/my-adverts', '/enquiries', '/billing'],
};

export function tabsFor(role: string, menu: Item[]): Item[] {
    const chosen = (first[role] ?? []).flatMap((page) => menu.filter((item) => item.href === page));
    return [...chosen, ...menu.filter((item) => !chosen.includes(item))].slice(0, 4);
}
