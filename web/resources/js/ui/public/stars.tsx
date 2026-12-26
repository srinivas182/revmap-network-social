import { StarFull } from '@/ui/icons';

export type StarCount = { average: number; count: number } | null;
export const reviewWords = (count: number) => `${count} ${count === 1 ? 'review' : 'reviews'}`;
const gold = 'text-[#ffc107]';
const grey = 'text-[#c3c8cf]';

/** Five stars, with half ones, in the gold of the website. */
export function StarRow({ value, size = 18 }: { value: number; size?: number }) {
    return (
        <span role="img" aria-label={`${value} of 5 stars`} className="inline-flex gap-0.5">{[1, 2, 3, 4, 5].map((at) => {
            const part = Math.max(0, Math.min(1, Math.round((value - at + 1) * 2) / 2));
            return <span key={at} aria-hidden className={`relative ${grey}`}><StarFull size={size} />{part > 0 && <span className={`absolute inset-0 overflow-hidden ${gold}`} style={{ width: `${part * 100}%` }}><StarFull size={size} /></span>}</span>;
        })}</span>
    );
}

/** The line under the name of an agent: 4.7 - 12 reviews. */
export function StarLine({ stars, className = '' }: { stars: StarCount; className?: string }) {
    return <span className={`inline-flex flex-wrap items-center justify-center gap-2 ${className}`}><StarRow value={stars?.average ?? 0} /><span className="text-ink-soft">{stars ? `${stars.average.toFixed(1)} - ${reviewWords(stars.count)}` : 'No reviews yet'}</span></span>;
}

const said = ['', 'Very bad', 'Not good', 'It was okay', 'Good', 'Excellent'];

/** Press a star. Arrow keys work too, because these are radio buttons. */
export function PickStars({ value, onPick, error }: { value: number; onPick: (stars: number) => void; error?: string }) {
    return (
        <fieldset aria-describedby={error ? 'stars-wrong' : undefined}>
            <legend className="w-full text-center text-lg font-semibold">How was it?</legend>
            <div className="mt-2 flex justify-center gap-1.5">{[1, 2, 3, 4, 5].map((at) => (
                <label key={at} className={`grid size-13 cursor-pointer place-items-center rounded-control transition-transform hover:scale-110 has-focus-visible:outline-3 has-focus-visible:outline-action ${at <= value ? gold : grey}`}>
                    <input type="radio" name="stars" className="sr-only" checked={value === at} onChange={() => onPick(at)} aria-label={`${at} ${at === 1 ? 'star' : 'stars'}, ${said[at]?.toLowerCase()}`} /><StarFull size={44} aria-hidden />
                </label>
            ))}</div>
            <p aria-live="polite" className="mt-1.5 min-h-6 text-center font-medium">{said[value]}</p>
            {error && <p id="stars-wrong" role="alert" className="text-center font-medium text-bad">{error}</p>}
        </fieldset>
    );
}
