import { Head, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { clockShortDay } from '@/lib/clock';
import { formatDay, formatMoney } from '@/lib/format';
import { Button } from '@/ui/button';
import { Notice } from '@/ui/card';
import { Check, ShieldCheck, Trash2 } from '@/ui/icons';
import { CampaignFrame, campaignSteps, SmallTitle, StepFoot } from './campaign-frame';
import { CampaignSign, waitWords } from './parts';
import { LegalContacts, legalGaps, OfferDetails, SaleMethod, SalesTeam, startData, tabOf, TabRow, tabs, times, toSend, type Data, type DetailsTab, type Errors, type SetData } from './setup-steps';

type PlanOne = { id: number; name: string; summary: string | null; points: string[]; days: number; price: number };
type Home = { id: number; address: string; price: string; link: string; zone: string; host: string; photo: string | null };
type Props = { atEnd: boolean; plans: PlanOne[]; pass: { name: string; until: string } | null; sees: Record<string, string>; labels: string[]; home: Home; data: Partial<Record<keyof Data, unknown>> | null; savedAt: string | null; now: string; mayShowBest: boolean; isClosedHere: string | null; agents: string[]; team: Record<string, string>; conditions: Record<string, string>; late: number };

const leads = ['Choose how the property is sold, and how much a buyer gives.', 'Who looks after the offers of this property.', 'The legal representatives for contracts and settlement.', 'How offers are collected, who hears of them, what buyers see, and what they must give.', '', '', 'This is what buyers see on the page of the property.'];
const VIEW = 6;
const last = tabs.length - 1;

/** A day that is chosen by hand must still come, by the clock where the property is. */
function lateDay(data: Data, zone: string): string | null {
    if (data.options.endless || data.options.starts || data.options.run !== null) return null;
    if (data.day === '') return 'Choose the end date.';
    const now = new Intl.DateTimeFormat('sv-SE', { timeZone: zone, dateStyle: 'short', timeStyle: 'short' }).format(new Date());
    return `${data.day} ${data.time}` <= now ? 'Choose a later day or time. This one is over.' : null;
}

/** The set-up of a campaign. It is kept as you go, and buyers see nothing until the launch. */
export default function SetUpOffers(props: Props) {
    const { home, now, savedAt, isClosedHere } = props;
    const [step, setStep] = useState(props.atEnd ? 3 : 0);
    const [tab, setTab] = useState<DetailsTab>(props.atEnd ? 'Requirements' : 'Notifications');
    const [furthest, setFurthest] = useState(props.data === null ? 0 : 3);
    const [openTab, setOpenTab] = useState(props.data === null ? 0 : last);
    const [data, setData] = useState<Data>(() => startData(props.data, now, home.zone, Object.keys(props.team)));
    const [errors, setErrors] = useState<Errors>({});
    const [state, setState] = useState<'saved' | 'saving' | 'open' | 'idle'>(savedAt ? 'saved' : 'idle');
    const [launching, setLaunching] = useState(false);
    const top = useRef<HTMLHeadingElement>(null);
    const set: SetData = (key, value) => { setData((all) => ({ ...all, [key]: value })); setState('open'); };
    const save = (then?: () => void) => { setState('saving'); router.put(`/offers/setup/${home.id}`, toSend(data), { preserveScroll: true, preserveState: true, showProgress: false, onSuccess: () => { setErrors({}); setState((was) => (was === 'saving' ? 'saved' : was)); then?.(); }, onError: (wrong) => { setErrors(wrong as Errors); setState('idle'); } }); };
    // Kept a moment after the last change, so nobody has to think of it.
    const latest = useRef(save);
    useEffect(() => { latest.current = save; });
    useEffect(() => { if (state !== 'open') return; const timer = setTimeout(() => latest.current(), 1500); return () => clearTimeout(timer); }, [state, data]);
    const go = (to: number, on?: DetailsTab) => { setStep(to); if (on) setTab(on); if (to < 4) setFurthest((was) => Math.max(was, to)); requestAnimationFrame(() => { top.current?.focus({ preventScroll: true }); window.scrollTo({ top: 0 }); }); };
    // One press is enough, also while it is saving by itself: the newer save takes the place of the older one.
    const next = () => {
        if (step === 2) { const gaps = legalGaps(data.legal); if (Object.keys(gaps).length > 0) { setErrors(gaps); return; } }
        if (step === 3 && tab === 'Countdown') { const wrong = lateDay(data, home.zone); if (wrong) { setErrors({ day: wrong } as Errors); return; } }
        const at = tabs.indexOf(tab);
        save(() => { if (step === 3 && at < last) { setOpenTab((was) => Math.max(was, at + 1)); go(3, tabs[at + 1]); } else go(Math.min(step + 1, 3)); });
    };
    const back = () => { const at = tabs.indexOf(tab); if (step === VIEW) go(3, 'Requirements'); else if (step === 3 && at > 0) go(3, tabs[at - 1]); else go(step - 1); };
    const show = (all: Errors) => { setErrors(all); const key = Object.keys(all)[0] ?? ''; if (key.startsWith('legal')) go(2); else if (key.startsWith('helpers')) go(1); else if (key === 'method' || key === 'type') go(0); else go(3, tabOf(key)); };
    const launch = () => {
        const gaps = legalGaps(data.legal);
        if (Object.keys(gaps).length > 0) { show(gaps); return; }
        setLaunching(true);
        router.post('/offers', { ...toSend(data), home: home.id }, { preserveState: true, onError: (wrong) => { setState('saved'); show(wrong as Errors); }, onFinish: () => setLaunching(false) });
    };
    const needsPlan = props.pass === null && props.plans.length > 0;
    const isDetails = step === 3;
    const isLastTab = isDetails && tab === 'Requirements';
    const text = state === 'saving' ? 'Saving' : state === 'saved' ? 'Saved automatically' : state === 'open' ? 'Saves by itself' : '';
    const general = Object.entries(errors).filter(([key]) => ['home', 'offer', 'method', 'type', 'plan', 'order', 'code'].includes(key));
    const shared = { data, set, errors };
    const button = <Button className="min-h-12 max-sm:w-full" busy={launching} busyText="Launching" disabled={isClosedHere !== null || needsPlan} onClick={launch}>{needsPlan ? 'Choose a plan first' : data.startDay ? 'Announce campaign' : 'Launch campaign'}</Button>;
    return (
        <>
            <Head title={`Set up offers for ${home.address}`} />
            <CampaignFrame title="Campaign setup" back={{ href: '/offers', label: 'Back to Offers' }} address={home.address} under={home.price} photo={home.photo} badge={{ label: 'Draft', tone: 'warn' }} heading="Listing setup" steps={campaignSteps} at={step} top={top} lead={leads[step] ?? ''} onStep={(to) => go(to)} done={(one) => one < 3 && one < furthest && (one !== 2 || Object.keys(legalGaps(data.legal)).length === 0)} foot="Changes autosave to draft until you publish."
                closed={(one) => (one === VIEW ? (furthest < 3 ? 'Complete previous step first' : null) : one > 3 ? 'After the launch' : one > furthest ? 'Complete previous step first' : null)}>
                {isClosedHere && <div className="mb-4"><Notice tone="warn">Offers are not open in {isClosedHere} yet.</Notice></div>}
                {general.map(([key, words]) => <div key={key} className="mb-4"><Notice tone="bad">{words}</Notice></div>)}
                {step === 0 && <SaleMethod {...shared} />}
                {step === 1 && <SalesTeam {...shared} agents={props.agents} team={props.team} />}
                {step === 2 && <LegalContacts {...shared} />}
                {isDetails && <><TabRow value={tab} onChange={(one) => go(3, one)} open={openTab} /><OfferDetails {...shared} tab={tab} now={now} zone={home.zone} address={home.address} agency={props.agents[0] ?? 'Your agent'} late={props.late} labels={props.labels} conditions={props.conditions} mayShowBest={props.mayShowBest} sees={props.sees}
                    launch={<div className="grid gap-4"><SmallTitle>Launch campaign</SmallTitle><PickPlan home={home.id} plans={props.plans} pass={props.pass} save={save} /><Notice><span className="flex gap-2.5"><ShieldCheck size={20} aria-hidden className="mt-0.5 shrink-0" />After the launch the rules stay the same for every buyer. You can still change the team, the legal contacts and the notifications, and give everyone more time.</span></Notice></div>} /></>}
                {step === VIEW && <BuyerView data={data} home={home} now={now} />}
                <StepFoot state={text} left={step === 0 ? <Button look="line" onClick={() => { if (window.confirm('Remove this draft?')) router.delete(`/offers/setup/${home.id}`); }}><Trash2 size={18} aria-hidden />Remove the draft</Button> : <Button look="line" onClick={back}>Back</Button>}>
                    {step === VIEW ? button : isLastTab ? <><Button look="line" className="min-h-12 max-sm:w-full" onClick={() => save(() => go(VIEW))}>Preview</Button>{button}</> : <Button className="min-h-12 max-sm:w-full" onClick={next}>Save and Next</Button>}
                </StepFoot>
            </CampaignFrame>
        </>
    );
}

/** Which plan this home gets. A free one runs at once, the others are paid first. */
function PickPlan({ home, plans, pass, save }: { home: number; plans: PlanOne[]; pass: Props['pass']; save: (then?: () => void) => void }) {
    const [busy, setBusy] = useState<number | null>(null);
    const [problem, setProblem] = useState<string>();
    if (pass) return <Notice tone="good"><strong className="block">{pass.name}</strong>This property can take offers until {formatDay(pass.until)}.</Notice>;
    if (plans.length === 0) return null;
    const choose = (id: number) => { setBusy(id); setProblem(undefined); save(() => router.post(`/offers/setup/${home}/plan`, { plan: id }, { preserveScroll: true, preserveState: true, onError: (wrong) => setProblem(Object.values(wrong)[0]), onFinish: () => setBusy(null) })); };
    return <section aria-label="Choose a plan"><h3 className="mb-2.5 font-semibold">Choose a plan for this property</h3>{problem && <div role="alert" className="mb-3"><Notice tone="bad">{problem}</Notice></div>}<ul className={`grid gap-3 ${plans.length > 1 ? 'md:grid-cols-2' : ''} ${plans.length > 2 ? 'xl:grid-cols-3' : ''}`}>{plans.map((one) => <li key={one.id} className="flex flex-col rounded-card border-2 border-line p-4"><strong className="text-lg">{one.name}</strong>{one.summary && <span className="text-ink-soft">{one.summary}</span>}<p className="my-2 text-2xl font-bold">{one.price === 0 ? 'Free' : formatMoney(one.price)}{one.price > 0 && <span className="text-base font-normal text-ink-soft"> with GST</span>}</p><ul className="mb-4 grid gap-1.5"><li className="flex gap-2"><Check size={19} aria-hidden className="mt-0.5 shrink-0 text-good" />Runs for {one.days} days</li>{one.points.map((point) => <li key={point} className="flex gap-2"><Check size={19} aria-hidden className="mt-0.5 shrink-0 text-good" />{point}</li>)}</ul><Button className="mt-auto w-full" look={one.price === 0 ? 'action' : 'line'} busy={busy === one.id} disabled={busy !== null} onClick={() => choose(one.id)}>{one.price === 0 ? `Use ${one.name}` : `Pay ${formatMoney(one.price)}`}</Button></li>)}</ul></section>;
}

/** The page of the property, as buyers will see it on the day of the launch. */
function BuyerView({ data, home, now }: { data: Data; home: Home; now: string }) {
    const { options } = data;
    const sees = (key: string) => options.public.includes(key) && (key === 'clock' || data.method !== 'tender');
    const day = (date: string, time: string) => `${clockShortDay(`${date}T12:00:00Z`, 'UTC')}, ${times.find((one) => one.value === time)?.label ?? time}`;
    const run = options.run ?? options.starts?.days ?? 0;
    const endsAt = options.run !== null ? new Date(new Date(now).getTime() + options.run * 86_400_000).toISOString() : `${data.day || now.slice(0, 10)}T06:00:00Z`;
    const at = times.find((one) => one.value === data.time)?.label ?? data.time;
    const closes = options.endless ? 'When you select a winner' : options.starts ? `${run} ${run === 1 ? 'day' : 'days'} after ${waitWords(options.starts)}, ${at}` : options.run !== null ? `${run} ${run === 1 ? 'day' : 'days'} after the start, ${at}` : day(data.day, data.time);
    const line: [string, string][] = [['Opens', data.startDay ? day(data.startDay, data.startTime) : 'With the launch'], ['Closes', closes], ['You select the winner', data.method !== 'tender' && (data.early || options.endless) ? 'Any time' : 'After it closes'], ['Contract', 'Goes to the winner'], ['Settlement', `${data.days} days after signing`]];
    return (
        <div className="grid gap-6"><CampaignSign campaign={{ endsAt, now, zone: home.zone, startsAt: null, takes: true, endless: options.endless, watchOnly: !options.take, hasClock: sees('clock'), waits: options.starts, label: options.label, price: home.price, count: sees('count') ? 0 : null, best: null, firm: sees('firm') ? 0 : null }}><span aria-hidden className="flex min-h-12 items-center justify-center rounded-control bg-action px-5 font-semibold">{!options.take ? 'Register' : data.type === 'interest' ? 'I am interested' : 'Make an offer'}</span></CampaignSign>
            {data.note && <p className="rounded-control bg-canvas px-4 py-3"><strong className="font-semibold">From the seller: </strong>{data.note}</p>}
            <section><h3 className="mb-2.5 font-semibold">What happens when</h3><ol className="ml-2.5 border-l-2 border-line">{line.map(([title, words]) => <li key={title} className="relative pb-4 pl-6 last:pb-0"><span aria-hidden className="absolute top-1.5 -left-[7px] size-3 rounded-pill bg-action" /><strong className="block">{title}</strong><span className="text-ink-soft">{words}</span></li>)}</ol></section></div>
    );
}
