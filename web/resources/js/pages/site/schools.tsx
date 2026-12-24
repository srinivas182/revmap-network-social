import { Link } from '@inertiajs/react';
import { Check } from 'lucide-react';

export type NearSchool = { slug: string; name: string; type: string; sector: string; km: number };
export type SchoolsNear = { zoned: { school: string; stage: string; year: number; slug: string | null }[]; near: NearSchool[] };
export const schoolTypes: Record<string, string> = { primary: 'Primary', secondary: 'Secondary', combined: 'Primary and secondary', special: 'Special' };
export const sectors: Record<string, string> = { government: 'Government', catholic: 'Catholic', independent: 'Independent', other: 'Not government' };

/** The zone comes first, because it decides where a child may go. Distance is a straight line. */
export function SchoolsPart({ zoned, near }: SchoolsNear) {
    const inside = new Set(zoned.map((one) => one.slug));
    return (
        <>
            {zoned.length > 0 && <><p className="mb-3 text-ink-soft">This home is in the zone of these government schools for {zoned[0]?.year}.</p>
                <ul className="mb-5 divide-y divide-line rounded-card border border-line">{zoned.map((one) => <li key={`${one.school}${one.stage}`} className="flex min-h-13 flex-wrap items-center justify-between gap-x-4 px-4 py-1.5"><span className="flex items-center gap-2"><Check size={19} aria-hidden className="shrink-0 text-good" />{one.slug ? <Link href={`/school/${one.slug}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.school}</Link> : <strong>{one.school}</strong>}</span><span className="text-ink-soft">{one.stage}</span></li>)}</ul></>}
            {near.length > 0 && <><h3 className="mb-2 font-semibold">{zoned.length > 0 ? 'Other schools nearby' : 'Closest schools'}</h3><SchoolRows schools={near.filter((one) => !inside.has(one.slug))} /></>}
            <p className="mt-2.5 text-sm text-ink-soft">{zoned.length > 0 && 'Zones: State of Victoria (Department of Education), CC BY 4.0. '}{near.length > 0 && 'Schools: ACARA. Distance in a straight line. '}Check with the school before you decide.</p>
        </>
    );
}

export function SchoolRows({ schools }: { schools: NearSchool[] }) {
    return <ul className="divide-y divide-line rounded-card border border-line bg-surface">{schools.map((one) => <li key={one.slug} className="flex items-center justify-between gap-4 px-4 py-2"><span className="min-w-0"><Link href={`/school/${one.slug}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.name}</Link><span className="block text-ink-soft">{schoolTypes[one.type]}, {sectors[one.sector]?.toLowerCase()}</span></span><span className="shrink-0 font-medium">{one.km < 0.1 ? 'Next door' : `${one.km} km`}</span></li>)}</ul>;
}
