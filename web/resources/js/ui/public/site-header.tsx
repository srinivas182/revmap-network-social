import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Menu, UserRound } from '@/ui/icons';

const link = 'inline-flex min-h-11 items-center px-2 whitespace-nowrap hover:underline max-md:hidden lg:px-3';

/** With a middle, such as the kinds of property on the search page, the logo stands on the left, as on the website. */
export function SiteHeader({ middle }: { middle?: ReactNode }) {
    const { auth: { user }, site, role } = usePage().props as unknown as { auth: { user: { name: string } | null }; site: boolean; role: { label: string } | null };
    return (
        <header className={`look-large grid h-16 grid-cols-[1fr_auto_1fr] items-center border-b border-line bg-surface px-4 ${middle ? 'md:h-15 md:px-6' : 'md:h-20 md:px-[4%]'}`}>
            {middle && <Link href="/" aria-label="Social Real Estate home" className="hidden min-h-11 items-center md:flex"><img src="/brand/logo.webp" alt="" width="480" height="133" className="h-12 w-auto" /></Link>}
            <div className={middle ? 'md:hidden' : ''}>
                <Link href="/" className={link}>Home</Link>{site && <Link href="/agents" className={link}>Compare Agents</Link>}
                <details className="relative md:hidden"><summary aria-label="Menu" className="-ml-2 grid size-11 cursor-pointer list-none place-items-center [&::-webkit-details-marker]:hidden"><Menu size={24} aria-hidden /></summary><nav aria-label="Menu" className="absolute top-12 -left-1 z-40 w-56 rounded-card border border-line bg-surface p-2 shadow-lg">{[['Home', '/'], ['Search', '/search'], ...(site ? [['Compare Agents', '/agents']] : []), ...(user ? [['Saved', '/saved'], ['My dashboard', '/dashboard']] : [['Join Now', '/join'], ['Login', '/login']])].map(([label, href]) => <Link key={href} href={href ?? '/'} className="flex min-h-11 items-center rounded-control px-3 font-medium hover:bg-canvas">{label}</Link>)}</nav></details>
            </div>
            {middle && <div className="max-md:hidden">{middle}</div>}
            <Link href="/" aria-label="Social Real Estate home" className={`grid min-h-11 place-items-center ${middle ? 'md:hidden' : ''}`}><img src="/brand/logo.webp" alt="" width="480" height="133" className="h-9 w-auto md:h-12" /></Link>
            <div className="flex items-center justify-end gap-1 md:gap-0">
                {user && <Link href="/dashboard" className={`${link} font-semibold`}>Dashboard</Link>}
                {user ? <Link href="/dashboard" className={`${link} max-w-44`}><span className="min-w-0 text-right leading-tight"><span className="block truncate">{user.name.split(' ')[0]}</span>{role && <span className="block truncate text-[0.8em] text-ink-soft">{role.label}</span>}</span></Link> : <><Link href="/join" className={link}>Join Now</Link>
                <span aria-hidden className="h-4.5 w-px bg-line-strong max-md:hidden" />
                <Link href="/login" className={link}>Login</Link></>}
                <Link href={user ? '/dashboard' : '/login'} aria-label={user && role ? `Your account, signed in as ${role.label}` : 'Your account'} className="grid size-11 place-items-center rounded-control md:ml-4 md:w-16 md:border md:border-line"><span className="grid size-7 place-items-center rounded-pill bg-commercial text-ink"><UserRound size={17} aria-hidden /></span></Link>
            </div>
        </header>
    );
}
