import { Link } from '@inertiajs/react';
import { Menu, UserRound } from 'lucide-react';

const link = 'inline-flex min-h-11 items-center px-3 hover:underline max-md:hidden';

export function SiteHeader() {
    return (
        <header className="grid h-16 grid-cols-[1fr_auto_1fr] items-center border-b border-line bg-surface px-4 md:h-20 md:px-[4%]">
            <div>
                <Link href="/" className={link}>Home</Link>
                <button type="button" aria-label="Menu" className="-ml-2 grid size-11 place-items-center md:hidden"><Menu size={24} aria-hidden /></button>
            </div>
            <Link href="/" aria-label="Social Real Estate home"><img src="/brand/logo.webp" alt="" width="480" height="133" className="h-9 w-auto md:h-12" /></Link>
            <div className="flex items-center justify-end">
                <Link href="/register" className={link}>Join Now</Link>
                <span aria-hidden className="h-4.5 w-px bg-line-strong max-md:hidden" />
                <Link href="/login" className={link}>Login</Link>
                <Link href="/login" aria-label="Your account" className="grid size-11 place-items-center rounded-control md:ml-4 md:w-16 md:border md:border-line"><span className="grid size-7 place-items-center rounded-pill bg-commercial text-ink"><UserRound size={17} aria-hidden /></span></Link>
            </div>
        </header>
    );
}
