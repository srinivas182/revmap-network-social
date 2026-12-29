import { ArrowRight, CircleCheck, X } from '@/ui/icons';
import { ButtonLink } from '@/ui/button';
import { formatNumber } from '@/lib/format';
import { Section, SiteShell } from '@/ui/public/site-shell';

type Props = { numbers: { all: number; off: number; answered: number; agents: number }; reasons: string[] };
const yes = [['Only people who were there', 'You can write after you sold, bought, rented or visited a home with that agent. The review says which.'], ['We ask everyone', 'After a sale we write to the seller and the buyer, happy or not. The agent cannot stop it.'], ['The agent may answer', 'The answer stands under the review. You can change your review at any time, and it then says so.'], ['The same check for all', 'We hold a review back only for its words, such as a phone number or a swear word. Never for its stars.']] as const;
const never = ['Take a review off because it has few stars', 'Take money for a better place or a better number', 'Pay or thank anyone with credits for a review', 'Let an agent change or delete a review'];

export default function Rules({ numbers, reasons }: Props) {
    return (
        <SiteShell title="How reviews work">
            <Section first title="How reviews work" text="Stars are only useful when you can believe them. These are our rules.">
                <ul className="grid gap-4 sm:grid-cols-2">{yes.map(([title, text]) => <li key={title} className="flex gap-3.5 rounded-2xl border border-line p-5"><CircleCheck size={24} aria-hidden className="text-good" /><div><h2 className="text-lg font-semibold">{title}</h2><p className="mt-1 text-ink-soft">{text}</p></div></li>)}</ul>
            </Section>
            <Section grey title="What we never do"><ul className="grid gap-3 sm:grid-cols-2">{never.map((one) => <li key={one} className="flex items-center gap-3 rounded-card bg-surface px-5 py-4 font-medium"><X size={20} aria-hidden className="text-bad" />{one}</li>)}</ul></Section>
            <Section title="When a review goes" text="Anyone can report a review. A person at SRE reads it within a day, and it stays on the site until then. It goes only for one of these.">
                <ul className="grid gap-2.5 sm:grid-cols-2">{reasons.map((one) => <li key={one} className="flex items-center gap-3"><ArrowRight size={18} aria-hidden className="text-action" />{one}</li>)}</ul>
                <dl className="mt-8 grid grid-cols-2 gap-3 lg:grid-cols-4">{([[numbers.all, 'Reviews on the site'], [numbers.agents, 'Agents with a review'], [numbers.answered, 'Answered by the agent'], [numbers.off, 'Taken off in the last year']] as const).map(([value, label]) => <div key={label} className="flex flex-col-reverse rounded-2xl bg-canvas p-5"><dt className="text-ink-soft">{label}</dt><dd className="text-3xl font-bold">{formatNumber(value)}</dd></div>)}</dl>
                <ButtonLink href="/agents" className="mt-8 max-sm:w-full">Find an agent</ButtonLink>
            </Section>
        </SiteShell>
    );
}
