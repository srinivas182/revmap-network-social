import { Link, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { Item } from '@/lib/menu';

const all: [string, string][] = [['/share', 'Overview'], ['/network', 'Who joined'], ['/share/homes', 'Homes'], ['/share/invite', 'Invite people'], ['/network/tree', 'Network tree'], ['/shares', 'My shares']];

/** Share and earn is six pages. They stand side by side on each of them, so nobody has to look in the menu. */
export function ShareTabs() {
    const { url, props } = usePage<{ menu: Item[] }>();
    const here = url.split('?')[0];
    const now = useRef<HTMLAnchorElement>(null);
    // On a phone the row is wider than the screen, so the page you are on is brought into view.
    useEffect(() => { const row = now.current?.closest('nav'); if (row && now.current) row.scrollLeft = now.current.offsetLeft - row.clientWidth / 2 + now.current.clientWidth / 2; }, []);
    const open = all.filter(([href]) => props.menu.some((item) => item.href === (href === '/share/homes' ? '/share' : href)));
    if (open.length < 2) return null;
    return (
        <nav aria-label="Share and earn" className="-mx-4 mb-5 relative overflow-x-auto px-4 [scrollbar-width:none] lg:mx-0 lg:px-0">
            <ul className="flex w-max gap-1.5 rounded-control bg-surface p-1.5 shadow-[0_1px_2px_#1018260a,0_6px_20px_#1018260d]">{open.map(([href, label]) => <li key={href}><Link href={href} ref={here === href ? now : undefined} aria-current={here === href ? 'page' : undefined} className="flex min-h-11 items-center rounded-lg px-4 font-medium whitespace-nowrap text-ink-soft transition hover:bg-canvas aria-[current]:bg-action aria-[current]:font-semibold aria-[current]:text-white">{label}</Link></li>)}</ul>
        </nav>
    );
}

/** Small buttons that choose what a list shows. */
/** With `asks`, the label stands above the buttons as a question. */
export function Chips<Key extends string>({ label, items, value, onChange, asks = false }: { asks?: boolean; label: string; items: { key: Key; label: string; total?: number }[]; value: Key; onChange: (key: Key) => void }) {
    const row = <div role="group" aria-label={label} className="flex flex-wrap gap-2">{items.map((one) => (
            <button key={one.key} type="button" aria-pressed={value === one.key} onClick={() => onChange(one.key)} className={`flex min-h-11 items-center gap-2 rounded-pill border px-4 font-medium transition ${value === one.key ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`}>{one.label}{one.total !== undefined && <span className={`rounded-pill px-2 text-sm font-semibold ${value === one.key ? 'bg-white/25' : 'bg-canvas text-ink-soft'}`}>{one.total}</span>}</button>
        ))}</div>;
    return asks ? <div><p aria-hidden className="mb-2 font-medium">{label}</p>{row}</div> : row;
}
