import { Check } from 'lucide-react';
import { ButtonLink } from '@/ui/button';
import { Section, SiteShell, wide } from '@/ui/public/site-shell';
import { audiences } from './audiences';

export default function People({ who, art }: { who: string; art: boolean }) {
    const one = audiences.find((some) => some.key === who);
    if (!one) return null;
    return (
        <SiteShell title={`For ${one.name.toLowerCase()}`}>
            <div className="bg-canvas"><div className={`${wide} grid items-center gap-6 py-10 md:grid-cols-[1.3fr_1fr] md:py-16`}>
                <div><p className="font-semibold text-action-dark">{one.name}</p><h1 className="mt-1 text-3xl font-bold sm:text-5xl sm:leading-tight">{one.heading}</h1><p className="mt-3 max-w-xl text-lg text-ink-soft">{one.intro}</p><div className="mt-6 flex flex-wrap gap-2.5"><ButtonLink href={one.join}>Join free</ButtonLink><ButtonLink href={who === 'sellers' ? '/agents' : '/search'} look="line">{who === 'sellers' ? 'Find an agent' : 'Look at homes'}</ButtonLink></div></div>
                {art ? <img src={`/brand/home/${one.key}.webp`} alt="" className="mx-auto w-full max-w-md mix-blend-multiply" /> : <span aria-hidden className={`mx-auto grid size-44 place-items-center rounded-pill text-white max-md:hidden ${one.colour}`}><one.icon size={84} /></span>}
            </div></div>
            <Section title="What you get"><ul className="mx-auto grid max-w-5xl gap-4 sm:grid-cols-2">{one.points.map(([title, text]) => <li key={title} className="flex gap-3.5 rounded-card border border-line p-5"><span aria-hidden className="grid size-8 shrink-0 place-items-center rounded-pill bg-good-soft text-good"><Check size={19} /></span><span><strong className="text-lg">{title}</strong><span className="mt-0.5 block text-ink-soft">{text}</span></span></li>)}</ul></Section>
            <Section grey title="Questions people ask"><div className="mx-auto max-w-3xl space-y-2.5">{one.questions.map(([ask, answer]) => <details key={ask} className="rounded-card border border-line bg-surface"><summary className="min-h-13 cursor-pointer px-4 py-3.5 font-semibold">{ask}</summary><p className="px-4 pb-4">{answer}</p></details>)}</div></Section>
        </SiteShell>
    );
}
