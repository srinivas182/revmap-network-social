import { Hook } from '@/ui/public/hook';
import { formatMoney } from '@/lib/format';
import { Check } from '@/ui/icons';
import { ButtonLink } from '@/ui/button';
import { Section, SiteShell, wide } from '@/ui/public/site-shell';
import { aboutStays, audiences, stays } from './audiences';

export default function People({ stays: hasStays, who, art, months, alone, prices }: { stays: boolean; who: string; art: boolean; months: number | null; alone: boolean; prices: { price: number; packages: { name: string; now: number; full: number }[] } | null }) {
    const one = [...audiences, stays].find((some) => some.key === who);
    if (!one) return null;
    const more = hasStays ? aboutStays[one.key] : undefined;
    const questions = [...questionsOf(one.key, one.questions, months, alone), ...(more ? [more] : [])];
    return (
        <SiteShell title={`For ${one.name.toLowerCase()}`}>
            <div className="bg-canvas"><div className={`${wide} grid items-center gap-6 py-10 md:grid-cols-[1.3fr_1fr] md:py-16`}>
                <div><p className="font-semibold text-action-dark">{one.name}</p><h1 className="mt-1 text-3xl font-bold sm:text-5xl sm:leading-tight">{one.heading}</h1><p className="mt-3 max-w-xl text-lg text-ink-soft">{one.intro}</p><div className="mt-6 flex flex-wrap gap-2.5">{who === 'stays' ? <><ButtonLink href="/stays">Find a stay</ButtonLink><ButtonLink href={one.join} look="line">Advertise my home</ButtonLink><ButtonLink href="/prices" look="line">Prices</ButtonLink></> : <><ButtonLink href={one.join}>Join free</ButtonLink><ButtonLink href={who === 'sellers' ? '/agents' : '/search'} look="line">{who === 'sellers' ? 'Find an agent' : 'Look at homes'}</ButtonLink></>}</div></div>
                {art ? <img src={`/brand/home/${one.key}.webp`} alt="" className="mx-auto w-full max-w-md mix-blend-multiply" /> : <span aria-hidden className={`mx-auto grid size-44 place-items-center rounded-pill text-white max-md:hidden ${one.colour}`}><one.icon size={84} /></span>}
            </div></div>
            <Section title="What you get"><ul className="mx-auto grid max-w-5xl gap-4 sm:grid-cols-2">{one.points.map(([title, text]) => <li key={title} className="flex gap-3.5 rounded-card border border-line p-5"><span aria-hidden className="grid size-8 shrink-0 place-items-center rounded-pill bg-good-soft text-good"><Check size={19} /></span><span><strong className="text-lg">{title}</strong><span className="mt-0.5 block text-ink-soft">{text}</span></span></li>)}</ul></Section>
            {who === 'sellers' && <Section grey title="What you do"><ol className="mx-auto grid max-w-5xl gap-4 sm:grid-cols-2 lg:grid-cols-4">{todo.map(([title, text], at) => <li key={title} className="rounded-card border border-line bg-surface p-5"><span aria-hidden className="grid size-10 place-items-center rounded-pill bg-action font-bold text-white">{at + 1}</span><strong className="mt-3 block text-lg">{title}</strong><span className="mt-0.5 block text-ink-soft">{text}</span></li>)}</ol></Section>}
            {who === 'sellers' && prices !== null && <Section title="What it costs" text={`For a home of ${formatMoney(prices.price * 100)}, with GST. You or your agent pays, and you see the price of your own home before anyone pays.`}><ul className="mx-auto grid max-w-4xl gap-4 sm:grid-cols-3">{prices.packages.map((some) => <li key={some.name} className="rounded-card border border-line p-5 text-center"><strong className="text-lg">{some.name}</strong><span className="mt-1 block text-3xl font-bold">{formatMoney(some.full)}</span><span className="text-ink-soft">{some.full > some.now ? `${formatMoney(some.now)} first, the rest later` : 'Paid once'}</span></li>)}</ul><p className="mt-5 text-center text-ink-soft">Asking agents, and comparing what they charge, is free.</p><p className="mt-4 text-center"><ButtonLink href="/prices" look="line">Type your own price</ButtonLink></p></Section>}
            {months !== null && who === 'sellers' && <div className="px-4 pb-12"><Hook title="Not sold yet? You do not pay again" href="/prices" button="See the prices">Pay for the package yourself, and it is good for {months} months. Pause, list again or take another agent, until your home is sold.</Hook></div>}
            {months !== null && who === 'agents' && <div className="px-4 pb-12"><Hook title="Taking over a home that did not sell?">The owner may have paid already. Then the package comes with the home, and you can put it back on the site.</Hook></div>}
            <Section grey title="Questions people ask"><div className="mx-auto max-w-3xl space-y-2.5">{questions.map(([ask, answer]) => <details key={ask} className="rounded-card border border-line bg-surface"><summary className="min-h-13 cursor-pointer px-4 py-3.5 font-semibold">{ask}</summary><p className="px-4 pb-4">{answer}</p></details>)}</div></Section>
        </SiteShell>
    );
}

const todo: [string, string][] = [['Join and add your home', 'Two minutes. Only you see it.'], ['Show that it is yours', 'One paper, such as a rates notice. A person at SRE looks at it.'], ['Choose an agent', 'Ask up to three. They tell you what they charge, and you compare.'], ['Follow it', 'Your agent puts it on the site. You see who looks, asks and visits.']];

/** Answers that depend on what is open today, so none of them is ever wrong. */
function questionsOf(who: string, usual: [string, string][], months: number | null, alone: boolean): [string, string][] {
    if (who === 'buyers') return [...usual, ['Who gets my name and number when I ask?', 'The agent or owner you ask, and the agency of that agent. We do not sell your details.']];
    if (who !== 'sellers') return usual;
    const mine = usual.map(([ask, answer]): [string, string] => [ask, ask === 'Can I list my home myself?' && alone ? 'Yes, in the states where it is open. Join as a seller, and you see if yours is one of them. You can also choose an agent.' : answer]);
    return months === null ? mine : [['My home did not sell. Do I pay again?', `Not if you paid for the package yourself. It is good for ${months} months from the day your home is listed, also with another agent, until the home is sold. A package that your agent paid ends when the agent takes the home off the market.`], ...mine];
}
