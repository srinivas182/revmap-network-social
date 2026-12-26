import { beforeEach, describe, expect, it, vi } from 'vitest';

const pages = '^/(?:$|(?:search|property)(?:/|$)|(?:about)$)';
const heard: Record<string, (event: unknown) => void> = {};
vi.mock('@inertiajs/react', () => ({ router: { on: (name: string, call: (event: unknown) => void) => { heard[name] = call; } } }));

beforeEach(() => { vi.resetModules(); document.head.innerHTML = ''; delete window.gtag; delete window.fbq; delete window.dataLayer; window.history.replaceState(null, '', '/search?q=ben@example.test'); });

describe('visitor numbers', () => {
    it('loads nothing without a yes, or on a private page', async () => {
        const { measure } = await import('./measure');
        measure({ google: null, meta: null, said: null, pages });
        measure({ google: 'G-ABC1234567', meta: '1', said: 'no', pages });
        window.history.replaceState(null, '', '/dashboard');
        measure({ google: 'G-ABC1234567', meta: '1', said: 'yes', pages });
        expect(document.head.querySelectorAll('script')).toHaveLength(0);
    });

    it('sends the page without what someone typed', async () => {
        const { measure } = await import('./measure');
        measure({ google: 'G-ABC1234567', meta: null, said: 'yes', pages });
        const sent = JSON.stringify((window.dataLayer ?? []).map((one) => Array.from(one as ArrayLike<unknown>)));
        expect(sent).toContain('/search"');
        expect(sent).not.toContain('ben@example.test');
        expect(document.head.querySelectorAll('script')).toHaveLength(1);
    });

    it('tells Meta nothing from a page with a search, and keeps the mark of an advert', async () => {
        const { measure } = await import('./measure');
        measure({ google: 'G-ABC1234567', meta: '1', said: 'yes', pages });
        expect(JSON.stringify(window.fbq?.queue)).not.toContain('PageView');
        vi.resetModules(); window.history.replaceState(null, '', '/about?utm_source=facebook&who=ben');
        const again = await import('./measure');
        again.measure({ google: 'G-ABC1234567', meta: null, said: 'yes', pages });
        const sent = JSON.stringify((window.dataLayer ?? []).map((one) => Array.from(one as ArrayLike<unknown>)));
        expect(sent).toContain('utm_source=facebook');
        expect(sent).not.toContain('ben');
    });

    it('opens a private page afresh', async () => {
        const { measure } = await import('./measure');
        measure({ google: 'G-ABC1234567', meta: null, said: 'yes', pages });
        const go = (path: string) => { const stop = vi.fn(); heard.before?.({ detail: { visit: { url: new URL(path, 'http://localhost:3000'), method: 'get', prefetch: true } }, preventDefault: stop }); return stop.mock.calls.length; };
        expect(go('/property/9')).toBe(0);
        expect(go('/login')).toBe(1);
    });
});
