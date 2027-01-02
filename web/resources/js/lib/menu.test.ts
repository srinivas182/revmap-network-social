import { expect, it } from 'vitest';
import { fits, groupMenu, tabsFor } from './menu';

const item = (href: string) => ({ label: href, href, icon: 'home' });

it('puts what a role does every day on top, every page once, and an unknown one under More', () => {
    const menu = ['/dashboard', '/leads', '/listings', '/offers', '/wallet', '/crm', '/helper', '/checks/7', '/something-new'].map(item);
    const agent = groupMenu('agent', menu);
    expect(agent.map((part) => part.title)).toEqual(['', 'Properties', 'Leads', 'Share and earn', 'My business', 'AI and automation', 'My account', 'More']);
    expect(agent[0]?.items.map((one) => one.href)).toEqual(['/dashboard', '/listings']);
    // An agency keeps its one page of leads on top.
    expect(groupMenu('agency', menu)[0]?.items.map((one) => one.href)).toEqual(['/dashboard', '/leads', '/listings']);
    expect(groupMenu('buyer', menu)[1]?.items.map((one) => one.href)).toEqual(['/listings', '/offers']);
    for (const role of ['agent', 'buyer', 'admin', 'nobody']) expect(groupMenu(role, menu).flatMap((part) => part.items).length).toBe(menu.length);
});

it('gives each role its own four places, and fills them when a page is off', () => {
    expect(tabsFor('agent', ['/dashboard', '/helper', '/search', '/messages', '/enquiries', '/inspections'].map(item)).map((one) => one.href)).toEqual(['/dashboard', '/enquiries', '/inspections', '/messages']);
    expect(tabsFor('agent', ['/dashboard', '/helper', '/search'].map(item)).map((one) => one.href)).toEqual(['/dashboard', '/helper', '/search']);
});

it('finds a page by other words too', () => {
    const approvals = { label: 'Approvals', href: '/admin/approvals', icon: 'checks' };
    expect(['Appr', 'agency', 'licence check'].every((words) => fits(approvals, words))).toBe(true);
    expect(fits(approvals, 'invoice')).toBe(false);
});
