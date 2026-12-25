import { Link } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { clockDay, clockTime } from '@/lib/clock';
import { ButtonLink } from '@/ui/button';
import { SiteShell, wide } from '@/ui/public/site-shell';

/** Someone without a key opened the link of a home. They read the suburb and the day, and nothing else. */
export default function StillEarly({ home, signedIn }: { home: { suburb: string; opens: string; slug: string }; signedIn: boolean }) {
    return <SiteShell title="Early Access"><div className={`${wide} py-14 text-center`}><span aria-hidden className="mx-auto grid size-20 place-items-center rounded-pill bg-action-soft text-action-dark"><Lock size={36} /></span><h1 className="mt-5 text-3xl font-bold sm:text-4xl">A home in {home.suburb} opens soon</h1><p className="mx-auto mt-3 max-w-lg text-lg text-ink-soft">Everyone sees it from {clockDay(home.opens, 'Australia/Melbourne')}, {clockTime(home.opens, 'Australia/Melbourne')}. Members see it now.</p><div className="mx-auto mt-6 grid max-w-md gap-2.5 sm:grid-cols-2"><ButtonLink href="/early" className="min-h-12">See Early Access</ButtonLink><ButtonLink href={`/suburb/${home.slug}`} look="line" className="min-h-12">Homes in {home.suburb}</ButtonLink></div>{!signedIn && <p className="mt-5">Were you invited? <Link href="/login" className="font-medium text-action-dark underline">Sign in</Link></p>}</div></SiteShell>;
}
