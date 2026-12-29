import { createInertiaApp, router } from '@inertiajs/react';
import { AppLayout } from '@/layouts/app-layout';
import { watch } from '@/lib/watch';
import { Broken } from '@/ui/broken';
import { say } from '@/ui/toast';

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
    router.on('networkError', () => say('You are not online now, or SRE does not answer. Please try again.', 'bad'));
}

createInertiaApp({
    pages: './pages',
    title: (title) => (title ? `${title} | Social Real Estate` : 'Social Real Estate'),
    layout: (name: string) => (ownLook.includes(name) || isPublic(name) ? null : AppLayout),
    withApp: (app) => <Broken>{app}</Broken>,
    progress: { color: '#eb0000' },
});
