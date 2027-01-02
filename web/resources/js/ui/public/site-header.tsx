import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { House, LogOut, Menu, UserRound } from '@/ui/icons';

const link = 'inline-flex min-h-11 items-center px-2 whitespace-nowrap hover:underline max-md:hidden lg:px-3';

/** With a middle, such as the kinds of property on the search page, the logo stands on the left, as on the website. */
export function SiteHeader({ middle }: { middle?: ReactNode }) {
    const { auth: { user }, site, hasStays, myRole: role } = usePage().props as unknown as { auth: { user: { name: string } | null }; site: boolean; hasStays?: boolean; myRole: { label: string } | null };
    const isHome = usePage().url.split('?')[0] === '/';
    return (
        <header className={`look-large grid h-16 grid-cols-[1fr_auto_1fr] items-center border-b border-line bg-surface px-4 ${middle ? 'md:h-15 md:px-6' : 'md:h-20 md:px-[4%]'}`}>
            {middle && <Link href="/" aria-label="Social Real Estate home" className="hidden min-h-11 items-center md:flex"><img src="/brand/logo.webp" alt="" width="480" height="133" className="h-12 w-auto" /></Link>}
            <div className={middle ? 'md:hidden' : ''}>
                <Link href="/" aria-current={isHome ? 'page' : undefined} className={`${link} aria-[current]:font-semibold aria-[current]:text-action`}>Home</Link>{site && <Link href="/agents" className={link}>Compare Agents</Link>}{hasStays && <Link href="/stays" className={`${link} relative mr-5`}>Stays<span className="absolute top-0 left-full -ml-4 rounded-pill bg-stay px-1.5 py-0.5 text-xs leading-none font-semibold text-white">New</span></Link>}
                <details className="relative md:hidden"><summary aria-label="Menu" className="-ml-2 grid size-11 cursor-pointer list-none place-items-center [&::-webkit-details-marker]:hidden"><Menu size={24} aria-hidden /></summary><nav aria-label="Menu" className="absolute top-12 -left-1 z-40 w-56 rounded-card border border-line bg-surface p-2 shadow-lg">{[['Home', '/'], ['Search', '/search'], ...(site ? [['Compare Agents', '/agents']] : []), ...(hasStays ? [['Stays', '/stays']] : []), ...(user ? [['Saved', '/saved'], ['My dashboard', '/dashboard']] : [['Join Now', '/join'], ['Login', '/login']])].map(([label, href]) => <Link key={href} href={href ?? '/'} className="flex min-h-11 items-center rounded-control px-3 font-medium hover:bg-canvas">{label}</Link>)}</nav></details>
            </div>
            {middle && <div className="max-md:hidden">{middle}</div>}
            <Link href="/" aria-label="Social Real Estate home" className={`grid min-h-11 place-items-center ${middle ? 'md:hidden' : ''}`}><img src="/brand/logo.webp" alt="" width="480" height="133" className="h-9 w-auto md:h-12" /></Link>
            <div className="flex items-center justify-end gap-1 md:gap-0">
                {user && <Link href="/dashboard" className={`${link} font-semibold`}>Dashboard</Link>}
                {!user && <><Link href="/join" className={link}>Join Now</Link>
                <span aria-hidden className="h-4.5 w-px bg-line-strong max-md:hidden" />
                <Link href="/login" className={link}>Login</Link></>}
                <Person name={user?.name ?? null} role={role?.label ?? null} />
            </div>
        </header>
    );
}

/** Who is signed in, and the way in or out. */
function Person({ name, role }: { name: string | null; role: string | null }) {
    const [open, setOpen] = useState(false);
    const box = useRef<HTMLDivElement>(null);
    useEffect(() => {
        if (!open) return;
        const outside = (event: PointerEvent) => !box.current?.contains(event.target as Node) && setOpen(false);
        const escape = (event: KeyboardEvent) => event.key === 'Escape' && setOpen(false);
        document.addEventListener('pointerdown', outside);
        document.addEventListener('keydown', escape);
        return () => { document.removeEventListener('pointerdown', outside); document.removeEventListener('keydown', escape); };
    }, [open]);
    const line = 'flex min-h-11 w-full items-center gap-3 rounded-control px-3 text-left font-medium hover:bg-canvas';
    return (
        <div ref={box} className="relative md:ml-2">
            <button type="button" aria-expanded={open} aria-label={name ? `Your account, ${name}${role ? `, signed in as ${role}` : ''}` : 'Your account'} onClick={() => setOpen(!open)} className="flex min-h-11 min-w-11 items-center justify-center gap-2.5 rounded-control hover:bg-canvas md:border md:border-line md:px-3">
                {name && <span className="min-w-0 max-w-32 text-right leading-tight max-md:hidden"><span className="block truncate">{name.split(' ')[0]}</span>{role && <span className="block truncate text-[0.8em] text-ink-soft">{role}</span>}</span>}
                <span className="grid size-7 shrink-0 place-items-center rounded-pill bg-commercial text-ink"><UserRound size={17} aria-hidden /></span>
            </button>
            {open && <div className="absolute top-full right-0 z-40 mt-1.5 w-52 rounded-card border border-line bg-surface p-2 text-base shadow-lg">
                <Link href="/dashboard" className={line}><House size={18} aria-hidden />Dashboard</Link>
                {name ? <button type="button" onClick={() => router.post('/sign-out')} className={line}><LogOut size={18} aria-hidden />Sign out</button> : <Link href="/login" className={line}><LogOut size={18} aria-hidden />Sign in</Link>}
            </div>}
        </div>
    );
}
