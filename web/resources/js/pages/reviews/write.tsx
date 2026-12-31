import { Link, useForm } from '@inertiajs/react';
import { Face } from '@/pages/site/agent-card';
import { Button, ButtonLink } from '@/ui/button';
import { TextField } from '@/ui/field';
import { Check, CircleCheck } from '@/ui/icons';
import { SiteShell } from '@/ui/public/site-shell';
import { PickStars } from '@/ui/public/stars';
import { TextArea } from '@/ui/text-area';

type Props = { token: string; agent: { name: string; slug: string; photo: string | null }; how: string; name: string; good: Record<string, string>; stars: number; done: 'live' | 'waiting' | 'stopped' | null; mine: { stars: number; good: string[]; again: boolean | null; words: string | null } | null };
const thanks = { live: ['Thank you', 'Your review is on the site now.'], waiting: ['Thank you', 'A person at SRE reads it first, because of something in your words. That takes a day at most.'], stopped: ['We will not ask again', 'You can still write a review here if you like.'] } as const;

/** One minute on a phone: stars, a few presses, and words only when someone wants to. */
export default function Write({ token, agent, how, name, good, stars, done, mine }: Props) {
    const first = agent.name.split(' ')[0] ?? agent.name;
    const form = useForm<{ stars: number; good: string[]; again: boolean | null; words: string; name: string }>({ stars: mine?.stars ?? stars, good: mine?.good ?? [], again: mine?.again ?? null, words: mine?.words ?? '', name });
    const { data } = form;
    const chip = (on: boolean) => `flex min-h-11 items-center justify-center gap-1.5 rounded-control border px-3 text-center leading-tight font-medium ${on ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`;
    return (
        <SiteShell title={`Review ${agent.name}`}>
            <div className="mx-auto w-full max-w-xl px-4 py-8 sm:py-12">
                <div className="text-center"><Face name={agent.name} photo={agent.photo} /><h1 className="mt-3 text-2xl font-bold sm:text-3xl">{done ? thanks[done][0] : `How was ${first}?`}</h1><p className="mt-1 text-ink-soft">{done ? thanks[done][1] : `${how} together. Good or bad, it helps the next person to choose.`}</p></div>
                {done && done !== 'stopped' ? <div className="mt-7 grid gap-3"><CircleCheck size={56} aria-hidden className="mx-auto mb-2 text-good" /><ButtonLink href={`/agent/${agent.slug}#review`}>See the reviews of {first}</ButtonLink><ButtonLink look="line" href="/search">Search homes</ButtonLink></div> : (
                    <form noValidate className="mt-7 space-y-6 rounded-2xl border border-line bg-surface p-5 shadow-sm sm:p-7" onSubmit={(event) => { event.preventDefault(); form.post(`/review/${token}`); }}>
                        <PickStars value={data.stars} onPick={(next) => form.setData('stars', next)} error={form.errors.stars} />
                        <fieldset><legend className="font-medium">What was good?</legend><div className="mt-2 grid grid-cols-2 gap-2">{Object.entries(good).map(([key, label]) => { const on = data.good.includes(key); return <button key={key} type="button" aria-pressed={on} onClick={() => form.setData('good', on ? data.good.filter((one) => one !== key) : [...data.good, key])} className={chip(on)}>{on && <Check size={16} aria-hidden />}{label}</button>; })}</div></fieldset>
                        <fieldset><legend className="font-medium">Would you choose {first} again?</legend><div className="mt-2 grid grid-cols-2 gap-2">{([[true, 'Yes'], [false, 'No']] as const).map(([value, label]) => <button key={label} type="button" aria-pressed={data.again === value} onClick={() => form.setData('again', data.again === value ? null : value)} className={chip(data.again === value)}>{label}</button>)}</div></fieldset>
                        <TextArea label="In your own words" help="You can leave this empty. No phone numbers, emails or web addresses please." rows={4} maxLength={1500} value={data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} />
                        <TextField label="Your name" help="We show your first name and one letter." required autoComplete="name" value={data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} />
                        <Button type="submit" busy={form.processing} busyText="Sending" className="min-h-13 w-full">{mine ? 'Save my review' : 'Send my review'}</Button>
                        <p className="text-center text-sm text-ink-soft">Nobody pays or gets paid for reviews here. <Link href="/reviews/rules" className="font-medium text-action-dark underline">How reviews work</Link></p>
                    </form>
                )}
            </div>
        </SiteShell>
    );
}
