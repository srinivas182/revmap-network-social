import { Link } from '@inertiajs/react';
import { formatShortDay } from '@/lib/format';
import { KeyRound, Lock } from '@/ui/icons';

/** Homes in Early Access that the agent shows as Coming soon. The suburb, the bedrooms and the day, and no more. */
export function ComingSoon({ homes }: { homes: { id: number | null; suburb: string; state: string; beds: number | null; opens: string }[] }) {
    if (homes.length === 0) return null;
    return (
        <section aria-label="Coming soon" className="mb-4 rounded-card border border-line bg-surface p-4">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-x-4 gap-y-1"><h2 className="text-lg font-bold">Coming soon</h2><Link href={homes.some((one) => one.id !== null) ? '/search?early=1' : '/early'} className="inline-flex min-h-11 items-center font-semibold text-action-dark underline">{homes.some((one) => one.id !== null) ? 'All my Early Access homes' : 'See them first with Early Access'}</Link></div>
            <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{homes.map((one, at) => <li key={at} className="flex items-center gap-3 rounded-control bg-canvas px-4 py-3">{one.id === null ? <Lock size={20} aria-hidden className="shrink-0 text-action-dark" /> : <KeyRound size={20} aria-hidden className="shrink-0 text-good" />}<span className="min-w-0"><strong className="block font-semibold">{one.beds ? `${one.beds} ${one.beds === 1 ? 'bedroom' : 'bedrooms'} in ${one.suburb}` : `A home in ${one.suburb}`}</strong><span className="text-sm text-ink-soft">{one.state}, opens for everyone {formatShortDay(one.opens)}</span>{one.id !== null && <Link href={`/property/${one.id}`} className="flex min-h-11 items-center font-semibold text-action-dark underline">Open it now</Link>}</span></li>)}</ul>
        </section>
    );
}
