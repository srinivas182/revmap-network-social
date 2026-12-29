import { createInertiaApp } from '@inertiajs/react';
import { AppLayout } from '@/layouts/app-layout';
import { watch } from '@/lib/watch';

// These pages bring their own full-page look.
const ownLook = ['sharing/print', 'welcome', 'error', 'access/login', 'access/join', 'access/protect', 'access/confirm', 'access/close', 'access/was-this-you', 'people/invitation', 'search/index', 'search/compare', 'search/stopped', 'sellers/stopped', 'inspections/door', 'inspections/visit', 'inbox/guest', 'assistant/call', 'ideas/wall', 'boosts/early', 'rentals/reference', 'market/range', 'market/how', 'reports/shared', 'boosts/not-yours', 'ideas/one', 'groups/all', 'groups/show', 'inbox/help', 'inbox/article', 'reviews/write', 'reviews/rules', 'tools/calculators', 'meet/door', 'campaigns/stop', 'campaigns/friend', 'regions/waiting', 'regions/waiting-stop'];
const isPublic = (name: string) => name.startsWith('site/') && !name.startsWith('site/admin');

if (typeof window !== 'undefined') {
    watch();
    // We put a new version live while this page was open, and its parts have other names now. Open it again, once.
    window.addEventListener('vite:preloadError', (event) => {
        const last = Number(sessionStorage.getItem('sre-new-version') ?? 0);
        if (Date.now() - last < 30_000) return;
        event.preventDefault();
        sessionStorage.setItem('sre-new-version', String(Date.now()));
        window.location.reload();
    });
}

createInertiaApp({
    pages: './pages',
    title: (title) => (title ? `${title} | Social Real Estate` : 'Social Real Estate'),
    layout: (name: string) => (ownLook.includes(name) || isPublic(name) ? null : AppLayout),
    progress: { color: '#eb0000' },
});
