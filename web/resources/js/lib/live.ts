import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

export type News = { me: number; line: { key: string; port: number | null } | null; alerts: number; chats: number };

const NAME = 'sre-news';
let started = false;
let isOpen = false;
const token = () => decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');

/** One line for the whole visit. It only says that there is something new; the page then asks for it. */
async function start(news: News) {
    if (started || !news.line) return;
    started = true;
    const found = await import('pusher-js').catch(() => null);
    if (!found) return;
    const { default: Pusher } = found;
    const secure = location.protocol === 'https:';
    const port = news.line.port ?? (Number(location.port) || (secure ? 443 : 80));
    const line = new Pusher(news.line.key, {
        cluster: 'own', wsHost: location.hostname, wsPort: port, wssPort: port, forceTLS: secure, enabledTransports: secure ? ['ws', 'wss'] : ['ws'], disableStats: true,
        channelAuthorization: { endpoint: '/broadcasting/auth', transport: 'ajax', headersProvider: () => ({ 'X-XSRF-TOKEN': token() }) },
    });
    line.connection.bind('state_change', ({ current }: { current: string }) => {
        const wasOpen = isOpen;
        isOpen = current === 'connected';
        // Something may have come while the line was down.
        if (isOpen && !wasOpen) window.dispatchEvent(new CustomEvent(NAME, { detail: 'all' }));
    });
    line.subscribe(`private-person.${news.me}`).bind('news', ({ what }: { what: string }) => window.dispatchEvent(new CustomEvent(NAME, { detail: what })));
}

/**
 * Calls back when there is something new about this, such as "thread.12" or "alerts".
 * Without the live line it looks every few seconds instead, and only while the page is on screen.
 */
export function useNews(what: string | null, onNews: () => void, seconds: number) {
    const news = (usePage().props as { myNews?: News | null }).myNews;
    const call = useRef(onNews);
    useEffect(() => { call.current = onNews; });
    useEffect(() => {
        if (news) void start(news);
        if (what === null) return;
        let last = Date.now();
        const go = () => { last = Date.now(); call.current(); };
        const hear = (event: Event) => { const about = (event as CustomEvent<string>).detail; if (about === what || about === 'all') go(); };
        const look = () => { if (document.visibilityState === 'visible') go(); };
        const timer = setInterval(() => { if (document.visibilityState === 'visible' && Date.now() - last >= (isOpen ? seconds * 10 : seconds) * 1000) go(); }, 1000);
        window.addEventListener(NAME, hear);
        document.addEventListener('visibilitychange', look);
        return () => { clearInterval(timer); window.removeEventListener(NAME, hear); document.removeEventListener('visibilitychange', look); };
    }, [what, seconds, news?.me]); // eslint-disable-line react-hooks/exhaustive-deps
}
