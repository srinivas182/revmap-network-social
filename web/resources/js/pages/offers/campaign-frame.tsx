import { Link } from '@inertiajs/react';
import { useEffect, useRef, type ReactNode, type Ref } from 'react';
import { Badge, Card } from '@/ui/card';
import { ArrowLeft, Check, Eye, FileText, HandCoins, ListUl, Timer, Users, type LucideIcon } from '@/ui/icons';
import type { Tone } from '@/ui/tone';

export type CampaignStep = { label: string; words: string; icon: LucideIcon };
/** The seven steps of a campaign, with the names agents know. */
export const campaignSteps: CampaignStep[] = [
    { label: 'Sale Method', words: 'Method and offer type', icon: HandCoins }, { label: 'Sales Team', words: 'Agents and support', icon: Users }, { label: 'Legal Contacts', words: 'Conveyancer details', icon: FileText }, { label: 'Offer Details', words: 'Notifications and settings', icon: ListUl },
    { label: 'Buyer Offers', words: 'Offers and bidding', icon: HandCoins }, { label: 'Timeline', words: 'Key campaign dates', icon: Timer }, { label: 'Property View', words: 'What buyers see', icon: Eye },
];

type Props = { title: string; back: { href: string; label: string }; address: string; under: string; photo: string | null; badge: { label: string; tone: Tone }; actions?: ReactNode; heading: string; steps: CampaignStep[]; at: number; /** Null: open. A word: why it is closed. */ closed: (step: number) => string | null; done: (step: number) => boolean; onStep: (step: number) => void; foot?: string; top?: Ref<HTMLHeadingElement>; lead: string; children: ReactNode };

/** One frame for the campaign of an agent and the offer of a buyer: the property on top, the steps on the left. */
export function CampaignFrame({ title, back, address, under, photo, badge, actions, heading, steps, at, closed, done, onStep, foot, top, lead, children }: Props) {
    const row = useRef<HTMLOListElement>(null);
    // On a phone the row of steps moves by itself, so the step of now is in sight.
    useEffect(() => { const one = row.current?.children[at] as HTMLElement | undefined; if (one && row.current) row.current.scrollTo({ left: one.offsetLeft - 16, behavior: 'smooth' }); }, [at]);
    const now = steps[at];
    const sign = (index: number) => <span className={`grid size-8 shrink-0 place-items-center rounded-pill text-sm font-bold ${index === at ? 'bg-action text-white' : done(index) ? 'bg-good-soft text-good' : 'bg-canvas text-ink-soft'}`}>{index !== at && done(index) ? <Check size={17} aria-hidden /> : index + 1}</span>;
    return (
        <>
            <div className="mb-4 flex flex-wrap items-center gap-x-4 gap-y-3 rounded-card bg-side p-4 text-white lg:mb-5">{photo && <img src={photo} alt="" className="h-14 w-20 shrink-0 rounded-control object-cover" />}<div className="min-w-0 flex-1 basis-48"><p className="text-white/80">{title}</p><h1 className="text-xl font-bold wrap-anywhere sm:text-2xl">{address}</h1><p className="text-white/80">{under}</p></div><div className="flex flex-wrap items-center gap-2"><Badge tone="info">Step {at + 1} of {steps.length}</Badge><Badge tone={badge.tone}>{badge.label}</Badge>{actions}</div></div>
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-[260px_minmax(0,1fr)] lg:items-start lg:gap-5">
                <nav aria-label="Steps" className="min-w-0 lg:sticky lg:top-20">
                    <Link href={back.href} className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline lg:hidden"><ArrowLeft size={18} aria-hidden />{back.label}</Link>
                    <ol ref={row} className="relative -mx-4 flex gap-2 overflow-x-auto px-4 pb-1 lg:hidden">{steps.map((one, index) => <li key={one.label} className="shrink-0"><button type="button" aria-current={index === at ? 'step' : undefined} disabled={closed(index) !== null} onClick={() => onStep(index)} className={`flex min-h-12 items-center gap-2 rounded-pill border py-1.5 pr-4 pl-2 font-medium disabled:opacity-50 ${index === at ? 'border-action bg-action-soft' : 'border-line bg-surface'}`}>{sign(index)}{one.label}</button></li>)}</ol>
                    <div className="hidden rounded-2xl border border-line bg-surface p-2.5 lg:block"><p className="px-3 pt-2 text-sm font-semibold tracking-wide text-ink-soft uppercase">{heading}</p><Link href={back.href} className="flex min-h-12 items-center gap-3 rounded-control px-3 font-medium hover:bg-canvas"><span className="grid size-8 place-items-center rounded-pill bg-canvas"><ArrowLeft size={17} aria-hidden /></span>{back.label}</Link>
                        <ol className="mt-1 grid gap-1 border-t border-line pt-2">{steps.map((one, index) => { const why = closed(index); return <li key={one.label}><button type="button" aria-current={index === at ? 'step' : undefined} disabled={why !== null} onClick={() => onStep(index)} className="flex min-h-14 w-full items-center gap-3 rounded-control px-3 text-left hover:bg-canvas disabled:opacity-55 aria-[current]:bg-action-soft">{sign(index)}<span className="leading-tight"><strong className="block font-semibold">{one.label}</strong><span className="text-sm text-ink-soft">{why ?? one.words}</span></span></button></li>; })}</ol>
                        {foot && <p className="px-3 pt-2 pb-1.5 text-sm text-ink-soft">{foot}</p>}</div>
                </nav>
                <Card><p className="text-sm font-semibold tracking-wide text-ink-soft uppercase">Step {at + 1} of {steps.length}</p><h2 ref={top} tabIndex={-1} className="text-2xl font-bold outline-none">{now?.label}</h2><p className="mt-1 mb-5 text-ink-soft">{lead}</p>{children}</Card>
            </div>
        </>
    );
}

/** The row under a step: back, what is saved, and the next step. */
export const StepFoot = ({ left, state, children }: { left: ReactNode; state: string; children: ReactNode }) => <div className="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">{left}<span role="status" className="flex items-center gap-1.5 text-sm text-ink-soft sm:ml-auto">{state.startsWith('Saved') && <Check size={16} aria-hidden className="text-good" />}{state}</span><div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:flex-col-reverse">{children}</div></div>;

export const SmallTitle = ({ children }: { children: ReactNode }) => <h3 className="flex items-center gap-3 text-sm font-semibold tracking-wide text-ink-soft uppercase after:h-px after:flex-1 after:bg-line">{children}</h3>;
