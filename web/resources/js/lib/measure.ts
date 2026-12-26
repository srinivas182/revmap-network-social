import { router } from '@inertiajs/react';

export type Measure = { google: string | null; meta: string | null; said: 'yes' | 'no' | null; pages: string };
type Tag = (...items: unknown[]) => void;
type Pixel = Tag & { queue: unknown[]; callMethod?: Tag; push?: Tag; loaded?: boolean; version?: string };
declare global { interface Window { dataLayer?: unknown[]; gtag?: Tag; fbq?: Pixel; _fbq?: Pixel } }

let on: { google: boolean; meta: boolean } | null = null;

const load = (address: string) => { const script = document.createElement('script'); script.async = true; script.src = address; document.head.append(script); };
/** Marks that an advert puts behind an address. Nothing else behind the question mark may leave this site. */
const isAdvertMark = (key: string) => /^(utm_[a-z]+|fbclid|gclid)$/.test(key);
const isClean = (address: string) => [...new URL(address, window.location.origin).searchParams.keys()].every(isAdvertMark);
/** Only the path, and the mark of an advert. What someone typed in a search stays here. */
const here = () => { const marks = new URLSearchParams([...new URLSearchParams(window.location.search)].filter(([key]) => isAdvertMark(key))).toString(); return `${window.location.origin}${window.location.pathname}${marks && `?${marks}`}`; };
const before = () => (document.referrer ? document.referrer.replace(/[?#].*$/, '') : '');
/** Meta reads the whole address by itself, and we cannot change that. So it hears nothing from a page with a search in its address. */
const mayMeta = () => isClean(window.location.href) && (!document.referrer.startsWith(window.location.origin) || isClean(document.referrer));

/** Someone opened a page. */
function page() {
    if (on?.google) window.gtag?.('event', 'page_view', { page_location: here(), page_referrer: before(), page_title: document.title });
    if (on?.meta && mayMeta()) window.fbq?.('track', 'PageView');
}

/** Something that matters happened, such as a question about a home. Never with a name, an email or a number. */
export function count(what: 'ask' | 'visit') {
    if (on?.google) window.gtag?.('event', { ask: 'generate_lead', visit: 'book_visit' }[what]);
    if (on?.meta && mayMeta()) window.fbq?.('track', { ask: 'Lead', visit: 'Schedule' }[what]);
}

/** Starts once, on a public page, for a visitor who said yes. Leaving the public pages loads the next page afresh, so nothing of these services is there. */
export function measure(one: Measure) {
    if (on || one.said !== 'yes' || !new RegExp(one.pages).test(window.location.pathname)) return;
    on = { google: one.google !== null, meta: one.meta !== null };
    if (one.google) {
        window.dataLayer = [];
        // Google reads the arguments object itself, so this cannot be an arrow function.
        window.gtag = function gtag() { window.dataLayer?.push(arguments); }; // eslint-disable-line prefer-rest-params
        window.gtag('js', new Date());
        window.gtag('config', one.google, { send_page_view: false, page_location: here(), page_referrer: before(), allow_google_signals: false, allow_ad_personalization_signals: false });
        load(`https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(one.google)}`);
    }
    if (one.meta) {
        const pixel = ((...items: unknown[]) => { if (pixel.callMethod) pixel.callMethod(...items); else pixel.queue.push(items); }) as Pixel;
        Object.assign(pixel, { queue: [], push: pixel, loaded: true, version: '2.0' });
        window.fbq = pixel; window._fbq = pixel;
        pixel('set', 'autoConfig', false, one.meta);
        pixel('init', one.meta);
        load('https://connect.facebook.net/en_US/fbevents.js');
    }
    page();
    const isPublic = new RegExp(one.pages);
    router.on('before', (event) => {
        const { url, method, prefetch } = event.detail.visit;
        if (method !== 'get' || isPublic.test(url.pathname)) return;
        event.preventDefault();
        if (!prefetch) window.location.assign(url.href);
    });
    let last = window.location.pathname;
    router.on('navigate', () => { if (window.location.pathname !== last) { last = window.location.pathname; setTimeout(page, 300); } });
}
