import { Card } from '@/ui/card';
import { ThumbsUp, TriangleAlert } from '@/ui/icons';
import { markColours, markWords, nearest, ScoreRing } from '@/ui/mark-face';

export type Rated = { isEnough: boolean; score: number | null; people: number | null; parts: Record<string, number>; liked: string[]; worries: string[] } | null;

/** For the agent and the seller: what buyers think, all together. Never who, and nothing before there are five. */
export function RatedCard({ rated }: { rated: Rated }) {
    if (rated === null) return null;
    return (
        <Card title="What buyers think" note="without names">
            {!rated.isEnough ? <p>It shows here when five buyers who rated this home let you see it. So nobody can guess who said what.</p> : <>
                <div className="flex items-center gap-4"><ScoreRing score={rated.score} size={84} /><div><p className="text-xl font-bold">{markWords[nearest(rated.score ?? 3)]}</p><p className="text-ink-soft">{rated.people} buyers rated it</p></div></div>
                <ul className="mt-4 grid gap-3">{Object.entries(rated.parts).map(([title, score]) => <li key={title}><span className="flex justify-between font-medium">{title}<strong className="tabular-nums">{score.toFixed(1)}</strong></span><span aria-hidden className="mt-1 block h-2 overflow-hidden rounded-pill bg-line"><span className="block h-full rounded-pill" style={{ width: `${(score / 5) * 100}%`, background: markColours[nearest(score)] }} /></span></li>)}</ul>
                {rated.liked.length > 0 && <p className="mt-4 flex gap-2.5"><ThumbsUp size={19} aria-hidden className="mt-0.5 shrink-0 text-good" /><span>They like: {rated.liked.join(', ').toLowerCase()}.</span></p>}
                {rated.worries.length > 0 && <p className="mt-2 flex gap-2.5"><TriangleAlert size={19} aria-hidden className="mt-0.5 shrink-0 text-bad" /><span>They worry about: {rated.worries.join(', ').toLowerCase()}. An answer on the page of the home helps.</span></p>}
            </>}
        </Card>
    );
}
