import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { Button, ButtonLink } from '@/ui/button';
import { Star } from '@/ui/icons';
import { Average, Complain, ReviewView, Spread, type AgentReviews, type ReviewCard } from './parts';

const reasons = { stranger: 'This person never dealt with the agent', private: 'It shows private details', rude: 'Insults or threats', untrue: 'Something in it is not true', rival: 'It is from a rival or a friend of the agent' };

/** The part with reviews on the page of an agent, under the same title as on the website before. */
export function ReviewsOnAgent({ id, name, reviews }: { id: number; name: string; reviews: AgentReviews }) {
    const [list, setList] = useState<ReviewCard[]>(reviews.reviews.list);
    const [more, setMore] = useState(reviews.reviews.more);
    const [busy, setBusy] = useState(false);
    const first = name.split(' ')[0] ?? name;
    const load = async () => {
        setBusy(true);
        const answer = await fetch(`/agents/${id}/reviews?skip=${list.length}`, { headers: { Accept: 'application/json' } }).catch(() => null);
        if (answer?.ok) { const next = (await answer.json()) as AgentReviews['reviews']; setList([...list, ...next.list]); setMore(next.more); }
        setBusy(false);
    };
    return (
        <section id="review" className="mt-10 scroll-mt-20">
            <h2 className="text-xl font-bold">Our Ratings and Reviews</h2>
            <p className="text-ink-soft">Read the latest reviews for {name}. <Link href="/reviews/rules" className="inline-flex min-h-11 items-center font-medium text-action-dark hover:underline">How reviews work</Link></p>
            {reviews.write && <div className="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-card border border-action bg-action-soft p-4"><p><strong className="block">{reviews.write.done ? 'You wrote a review' : `How was ${first}?`}</strong>{reviews.write.how} together. {reviews.write.done ? 'You can change it.' : 'It takes one minute.'}</p><ButtonLink href={`/review/${reviews.write.token}`} className="max-sm:w-full">{reviews.write.done ? 'Change my review' : 'Write a review'}</ButtonLink></div>}
            {reviews.count === 0 ? <div className="mt-4 rounded-card border border-line p-6 text-center"><Star size={30} aria-hidden className="mx-auto text-ink-soft" /><p className="mt-2 font-semibold">No reviews yet</p><p className="text-ink-soft">People who sell, buy, rent or visit a home with {first} can write one.</p></div> : (
                <div className="mt-4 grid gap-8 lg:grid-cols-[20rem_1fr] lg:gap-12">
                    <div className="h-fit space-y-5 rounded-2xl border border-line bg-surface p-5 shadow-sm">
                        <Average numbers={reviews} /><Spread spread={reviews.spread} count={reviews.count} />
                        {reviews.again !== null && <p className="border-t border-line pt-4"><strong className="text-2xl text-good">{reviews.again}%</strong> would choose {first} again</p>}
                        {reviews.good.length > 0 && <div className="border-t border-line pt-4"><h3 className="font-semibold">What people like</h3><ul className="mt-2 flex flex-wrap gap-2">{reviews.good.map((one) => <li key={one.label} className="rounded-pill bg-good-soft px-3 py-1 text-sm font-medium text-[#0b5c3a]">{one.label} <strong>{one.total}</strong></li>)}</ul></div>}
                    </div>
                    <div><ul className="divide-y divide-line *:py-5 *:first:pt-0">{list.map((one) => <li key={one.id}><ReviewView one={one} agent={first}>{reviews.mayComplain && <Complain id={one.id} reasons={reasons} />}</ReviewView></li>)}</ul>{more && <Button look="line" busy={busy} onClick={load} className="mt-2 w-full">Show more reviews</Button>}</div>
                </div>
            )}
        </section>
    );
}
