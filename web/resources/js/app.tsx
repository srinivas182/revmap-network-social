import { createInertiaApp, router } from '@inertiajs/react';
import { AppLayout } from '@/layouts/app-layout';
import { watch } from '@/lib/watch';
import { Broken } from '@/ui/broken';
import { say } from '@/ui/toast';

// These pages bring their own full-page look.
const ownLook = ['sharing/print', 'rewards/gift', 'welcome', 'error', 'access/login', 'access/join', 'access/protect', 'access/confirm', 'access/close', 'access/was-this-you', 'people/invitation', 'search/index', 'search/compare', 'search/stopped', 'sellers/stopped', 'inspections/door', 'inspections/visit', 'inbox/guest', 'assistant/call', 'ideas/wall', 'boosts/early', 'rentals/reference', 'market/range', 'market/how', 'reports/shared', 'boosts/not-yours', 'ideas/one', 'groups/all', 'groups/show', 'inbox/help', 'inbox/article', 'reviews/write', 'reviews/rules', 'tools/calculators', 'meet/door', 'campaigns/stop', 'campaigns/friend', 'regions/waiting', 'regions/waiting-stop', 'records/helper', 'stays/show', 'stays/search', 'stays/booked'];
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
    // A row of tabs that goes on to the side opens with the chosen one in sight.
    router.on('navigate', () => setTimeout(() => document.querySelectorAll<HTMLElement>(':is(nav, ol, [role=group], [role=tablist]).overflow-x-auto').forEach((row) => {
        const one = row.querySelector<HTMLElement>('[aria-current]:not([aria-current=false]), [aria-selected=true], [aria-pressed=true]');
        if (one && row.scrollWidth > row.clientWidth) row.scrollLeft += one.getBoundingClientRect().left + one.clientWidth / 2 - (row.getBoundingClientRect().left + row.clientWidth / 2);
    }), 60));
    // An answer that is not a page, such as while a new version starts, would cover everything with an empty white box.
    router.on('httpException', (event) => {
        const { status } = event.detail.response;
        event.preventDefault();
        say(status === 429 ? 'That was a little too fast. Please wait a minute and try again.' : status === 419 ? 'You were away for a while. Open the page again, then send it once more.' : 'That did not work, and nothing was sent. Please try again in a minute.', 'bad');
    });
    // A form with a mistake leads to it, on every page. A window over the page comes first.
    router.on('error', () => setTimeout(() => {
        const place = [...document.querySelectorAll('dialog[open]')].at(-1) ?? document.querySelector('main') ?? document.body;
        const wrong = [...place.querySelectorAll<HTMLElement>('[role=alert]')].find((one) => one.offsetParent !== null && one.textContent?.trim() !== '');
        wrong?.scrollIntoView({ block: 'center', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        const id = wrong?.id.replace(/-note$/, '');
        if (id) document.getElementById(id)?.focus({ preventScroll: true });
    }, 60));
    // Links read ahead when the mouse is near them, and pages look for news by themselves. When one of those stops, nobody asked, so nobody hears it.
    let asked: { url: string; isRead: boolean; again: boolean } | null = null;
    let leaving = false;
    window.addEventListener('pagehide', () => { leaving = true; });
    window.addEventListener('pageshow', () => { leaving = false; });
    router.on('start', (event) => {
        const { visit } = event.detail;
        if (!visit.prefetch && !visit.async) asked = { url: visit.url.href, isRead: visit.method === 'get', again: asked?.url === visit.url.href && asked.again };
    });
    router.on('success', () => { asked = null; });
    // A line that went dead without a word would say "Saving" for ever. Then we stop, and say what to do. Sending files has all the time it needs.
    let wait: ReturnType<typeof setTimeout> | undefined;
    router.on('start', (event) => {
        const { visit } = event.detail;
        if (visit.prefetch || visit.async || visit.forceFormData || visit.data instanceof FormData) return;
        clearTimeout(wait);
        wait = setTimeout(() => {
            router.cancelAll({ async: false, prefetch: false });
            say(visit.method === 'get' ? 'SRE did not answer in time. Please press it once more.' : 'SRE did not answer in time. What you typed is still here. Please press it once more.', 'bad');
        }, visit.method === 'post' ? 90_000 : 40_000);
    });
    router.on('finish', (event) => { if (!event.detail.visit.async && !event.detail.visit.prefetch) clearTimeout(wait); });
    router.on('networkError', () => {
        const last = asked;
        if (leaving || last === null) return;
        // A line that stopped for a moment: a page is asked for once more. A form is never sent twice.
        if (last.isRead && !last.again && navigator.onLine) { asked = { ...last, again: true }; setTimeout(() => router.visit(last.url, { preserveState: true, preserveScroll: true }), 900); return; }
        asked = null;
        say(navigator.onLine ? 'SRE did not answer just now. Please press it once more.' : 'You are not online now. Please try again when you are.', 'bad');
    });
}

createInertiaApp({
    pages: './pages',
    title: (title) => (title ? `${title} | Social Real Estate` : 'Social Real Estate'),
    layout: (name: string) => (ownLook.includes(name) || isPublic(name) ? null : AppLayout),
    withApp: (app) => <Broken>{app}</Broken>,
    progress: { color: '#eb0000' },
});
