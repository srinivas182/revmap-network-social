import { expect, it } from 'vitest';
import { groupMenu, tabsFor } from './menu';

const item = (href: string) => ({ label: href, href, icon: 'home' });

it('puts every page in one part, and an unknown one under More', () => {
    const menu = ['/dashboard', '/leads', '/listings', '/wallet', '/something-new', '/help'].map(item);
    const parts = groupMenu(menu);
    expect(parts.map((part) => part.title)).toEqual(['', 'Homes', 'Share and earn', 'More']);
    expect(parts.flatMap((part) => part.items).length).toBe(menu.length);
});

it('gives each role its own four places, and fills them when a page is off', () => {
    expect(tabsFor('agent', ['/dashboard', '/helper', '/search', '/messages', '/leads', '/inspections'].map(item)).map((one) => one.href)).toEqual(['/dashboard', '/leads', '/inspections', '/messages']);
    expect(tabsFor('agent', ['/dashboard', '/helper', '/search'].map(item)).map((one) => one.href)).toEqual(['/dashboard', '/helper', '/search']);
});
