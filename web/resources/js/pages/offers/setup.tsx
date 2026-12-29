import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { clockDate, clockShortDay } from '@/lib/clock';
import { formatDay, formatMoney, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Chips } from '@/pages/sharing/tabs';
import { Badge, Card, Notice } from '@/ui/card';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { ArrowLeft, Check, HandCoins, ListUl, ShieldCheck, Timer, Trash2, Users, X, FileText, Eye, type LucideIcon } from '@/ui/icons';
import { TextArea } from '@/ui/text-area';
import { times } from './board';

type Legal = { firm: string; name: string; email: string; phone: string; address: string; reference: string };
type Options = { buyers: string[]; public: string[]; label: string | null; starts: { offers: number; days: number; at: string } | null; firm: boolean; deposit: number | null; near: boolean };
type PlanOne = { id: number; name: string; summary: string | null; points: string[]; days: number; price: number };
type Data = { options: Options; method: string; type: string; helpers: number[]; legal: Legal; startDay: string; startTime: string; clock: boolean; tells: boolean; day: string; time: string; late: boolean; early: boolean; shows: 'none' | 'count' | 'best'; id: boolean; deposit: string; days: string; conditions: string[]; note: string };
type Home = { id: number; address: string; price: string; link: string; zone: string; host: string; photo: string | null };
type Props = { atEnd: boolean; plans: PlanOne[]; pass: { name: string; until: string } | null; sees: Record<string, string>; labels: string[]; home: Home; data: Partial<Record<keyof Data, unknown>> | null; savedAt: string | null; now: string; mayShowBest: boolean; isClosedHere: string | null; agent: string | null; team: Record<string, string>; conditions: Record<string, string>; late: number };
type Set = <Key extends keyof Data>(key: Key, value: Data[Key]) => void;

const steps: [string, string, LucideIcon][] = [['Way to sell', 'Method and kind of offer', HandCoins], ['Sales team', 'Who looks after it', Users], ['Conveyancer', 'Of the seller', FileText], ['Time', 'Opens and closes', Timer], ['Rules', 'What buyers give and see', ListUl], ['Preview', 'Look, then open', Eye]];
const methods: [string, string, string][] = [['treaty', 'Private treaty', 'A price, and private talks. The usual way for a house.'], ['tender', 'Tender', 'Sealed offers until a day. Nobody sees the others.'], ['interest', 'Expression of interest', 'First see who wants it, and at what price.']];
const kinds: [string, string, string, [boolean, string][]][] = [
    ['interest', 'Express interest', 'The easiest. Buyers answer in a minute.', [[true, 'A price and a few words'], [false, 'No ID'], [false, 'No terms']]],
    ['intent', 'Show intent', 'A full offer, from people we know.', [[true, 'Price, deposit, days and conditions'], [true, 'ID, when you ask for it'], [false, 'No conveyancer needed']]],
    ['serious', 'Serious buyers', 'From buyers who are ready to sign.', [[true, 'Price, deposit, days and conditions'], [true, 'ID, always'], [true, 'The name of their conveyancer']]],
];
const noLegal: Legal = { firm: '', name: '', email: '', phone: '', address: '', reference: '' };

const usual: Options = { buyers: ['count', 'clock'], public: ['count', 'clock'], label: null, starts: null, firm: false, deposit: null, near: true };
/** Prices of others are shown only where the state allows it, and never with sealed offers. */
const prices = ['rank', 'best', 'values'];

const start = (props: Props): Data => {
    const old = (props.data ?? {}) as Partial<Data>;
    const text = (value: unknown, usual: string) => (value === null || value === undefined ? usual : String(value));
    return { options: { ...usual, ...(old.options ?? {}) }, method: text(old.method, 'treaty'), type: text(old.type, 'intent'), helpers: old.helpers ?? [], legal: { ...noLegal, ...Object.fromEntries(Object.entries(old.legal ?? {}).map(([key, value]) => [key, value ?? ''])) }, startDay: text(old.startDay, ''), startTime: text(old.startTime, '09:00'), clock: old.clock ?? true, tells: old.tells ?? true, day: text(old.day, clockDate(new Date(new Date(props.now).getTime() + 7 * 86_400_000).toISOString(), props.home.zone)), time: text(old.time, '17:00'), late: old.late ?? true, early: old.early ?? true, shows: old.shows ?? 'count', id: old.id ?? true, deposit: text(old.deposit, '10'), days: text(old.days, '60'), conditions: old.conditions ?? ['finance', 'building'], note: text(old.note, '') };
};
/** Empty boxes are not sent, so a half-filled step can be kept. */
const toSend = (data: Data) => ({ ...data, startDay: data.startDay || null, startTime: data.startDay ? data.startTime : null, day: data.day || null, note: data.note || null, deposit: data.deposit === '' ? null : Number(data.deposit), days: Number(data.days), legal: Object.fromEntries(Object.entries(data.legal).map(([key, value]) => [key, value || null])) });

/** Six short steps, kept as you go. Buyers see nothing until the last button. */
export default function SetUpOffers(props: Props) {
    const { home, now, savedAt, isClosedHere } = props;
    const [step, setStep] = useState(props.atEnd ? steps.length - 1 : 0);
    const [furthest, setFurthest] = useState(props.data === null ? 0 : steps.length - 1);
    const [data, setData] = useState<Data>(() => start(props));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [state, setState] = useState<'saved' | 'saving' | 'open' | 'idle'>(savedAt ? 'saved' : 'idle');
    const top = useRef<HTMLHeadingElement>(null);
    const set: Set = (key, value) => { setData((all) => ({ ...all, [key]: value })); setState('open'); };
    const save = (then?: () => void) => { setState('saving'); router.put(`/offers/setup/${home.id}`, toSend(data), { preserveScroll: true, preserveState: true, onSuccess: () => { setErrors({}); setState('saved'); then?.(); }, onError: (wrong) => { setErrors(wrong as Record<string, string>); setState('open'); } }); };
    // Kept a moment after the last change, so nobody has to think of it.
    const latest = useRef(save);
    useEffect(() => { latest.current = save; });
    useEffect(() => { if (state !== 'open') return; const timer = setTimeout(() => latest.current(), 1500); return () => clearTimeout(timer); }, [state, data]);
    const go = (to: number) => { setStep(to); setFurthest((was) => Math.max(was, to)); requestAnimationFrame(() => { top.current?.focus({ preventScroll: true }); window.scrollTo({ top: 0 }); }); };
    const openIt = () => { setState('saving'); router.post('/offers', { ...toSend(data), home: home.id }, { preserveState: true, onError: (wrong) => { const all = wrong as Record<string, string>; setErrors(all); setState('saved'); const key = Object.keys(all)[0] ?? ''; go(key.startsWith('legal') ? 2 : key.startsWith('helpers') ? 1 : ['day', 'time', 'startDay', 'startTime'].includes(key) || key.startsWith('options.starts') || key === 'options.label' ? 3 : ['deposit', 'days', 'shows', 'conditions', 'note'].includes(key) || key.startsWith('options') ? 4 : 5); } }); };
    const [title, Icon] = [steps[step]?.[0] ?? '', steps[step]?.[2] ?? HandCoins];
    const isLast = step === steps.length - 1;
    const needsPlan = props.pass === null && props.plans.length > 0;
    const parts: ReactNode[] = [
        <WayToSell key="0" {...{ data, set }} />, <Team key="1" {...{ data, set, errors }} agent={props.agent} team={props.team} />, <Conveyancer key="2" {...{ data, set, errors }} />,
        <Times key="3" {...{ data, set, errors, now }} zone={home.zone} late={props.late} labels={props.labels} />, <RulesStep key="4" {...{ data, set, errors }} conditions={props.conditions} mayShowBest={props.mayShowBest} sees={props.sees} />, <Preview key="5" {...{ data, now, home }} conditions={props.conditions} team={props.team} agent={props.agent} go={go} sees={props.sees} plans={props.plans} pass={props.pass} save={save} />,
    ];
    return (
        <>
            <Head title={`Set up offers for ${home.address}`} />
            <Link href="/offers" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Offers</Link>
            <div className="mb-4 flex flex-wrap items-center gap-4 rounded-card bg-side p-4 text-white lg:mb-5">{home.photo && <img src={home.photo} alt="" className="h-14 w-20 shrink-0 rounded-control object-cover" />}<div className="min-w-0 flex-1 basis-48"><h1 className="text-xl font-bold wrap-anywhere sm:text-2xl">{home.address}</h1><p className="text-white/80">{home.price}</p></div><div className="flex items-center gap-2"><Badge tone="info">Step {step + 1} of {steps.length}</Badge><Badge tone="warn">Draft</Badge></div></div>
            {isClosedHere && <div className="mb-4"><Notice tone="warn">Offers are not open in {isClosedHere} yet.</Notice></div>}
            <div className="grid gap-4 lg:grid-cols-[250px_1fr] lg:items-start lg:gap-5">
                <nav aria-label="Steps" className="lg:sticky lg:top-20">
                    <ol className="flex gap-1.5 lg:hidden">{steps.map(([label], at) => <li key={label} className="flex-1"><button type="button" aria-label={`Step ${at + 1}: ${label}`} aria-current={at === step ? 'step' : undefined} disabled={at > furthest} onClick={() => go(at)} className="grid min-h-11 w-full place-items-center"><span className={`block h-2 w-full rounded-pill ${at === step ? 'bg-action' : at <= furthest ? 'bg-action/40' : 'bg-line'}`} /></button></li>)}</ol>
                    <div className="hidden rounded-2xl border border-line bg-surface p-2.5 lg:block"><ol className="grid gap-1">{steps.map(([label, words], at) => <li key={label}><button type="button" aria-current={at === step ? 'step' : undefined} disabled={at > furthest} onClick={() => go(at)} className="flex min-h-14 w-full items-center gap-3 rounded-control px-3 text-left hover:bg-canvas disabled:opacity-50 aria-[current]:bg-action-soft"><span className={`grid size-8 shrink-0 place-items-center rounded-pill text-sm font-bold ${at === step ? 'bg-action text-white' : at < step || at < furthest ? 'bg-good-soft text-good' : 'bg-canvas text-ink-soft'}`}>{at !== step && at < Math.max(step, furthest) ? <Check size={17} aria-hidden /> : at + 1}</span><span className="leading-tight"><strong className="block font-semibold">{label}</strong><span className="text-sm text-ink-soft">{words}</span></span></button></li>)}</ol></div>
                </nav>
                <Card>
                    <h2 ref={top} tabIndex={-1} className="mb-5 flex items-center gap-2.5 text-2xl font-bold outline-none"><Icon size={24} aria-hidden className="text-action" />{title}</h2>
                    {Object.entries(errors).filter(([key]) => ['home', 'offer', 'method', 'type', 'plan', 'order', 'code'].includes(key)).map(([key, words]) => <div key={key} className="mb-4"><Notice tone="bad">{words}</Notice></div>)}
                    {parts[step]}
                    <div className="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                        {step === 0 ? <Button look="line" onClick={() => { if (window.confirm('Remove this draft?')) router.delete(`/offers/setup/${home.id}`); }}><Trash2 size={18} aria-hidden />Remove the draft</Button> : <Button look="line" onClick={() => go(step - 1)}>Back</Button>}
                        <span role="status" className="text-sm text-ink-soft">{state === 'saving' ? 'Saving' : state === 'saved' ? 'Saved' : state === 'open' ? 'Saves by itself' : ''}</span>
                        {isLast ? <Button className="min-h-12 max-sm:w-full" disabled={state === 'saving' || isClosedHere !== null || needsPlan} onClick={openIt}>{needsPlan ? 'Choose a plan first' : data.startDay ? 'Announce it' : 'Open for offers'}</Button> : <Button className="min-h-12 max-sm:w-full" disabled={state === 'saving'} onClick={() => save(() => go(step + 1))}>Save and go on</Button>}
                    </div>
                </Card>
            </div>
        </>
    );
}

const pick = 'flex cursor-pointer flex-col rounded-card border-2 border-line p-4 has-checked:border-action has-checked:bg-action-soft has-focus-visible:outline-3 has-focus-visible:outline-action';

function WayToSell({ data, set }: { data: Data; set: Set }) {
    return (
        <div className="grid gap-6">
            <fieldset><legend className="mb-2.5 font-semibold">How is this home sold?</legend><div className="grid gap-3 md:grid-cols-3">{methods.map(([key, label, words]) => <label key={key} className={pick}><input type="radio" name="method" className="sr-only" checked={data.method === key} onChange={() => set('method', key)} /><strong>{label}</strong><span className="text-ink-soft">{words}</span></label>)}</div></fieldset>
            <fieldset><legend className="mb-2.5 font-semibold">How much does a buyer give?</legend><div className="grid gap-3 md:grid-cols-3">{kinds.map(([key, label, words, facts]) => <label key={key} className={pick}><input type="radio" name="type" className="sr-only" checked={data.type === key} onChange={() => set('type', key)} /><span className="flex flex-wrap items-center gap-2"><strong>{label}</strong>{key === 'serious' && <Badge tone="info">We recommend this</Badge>}</span><span className="text-ink-soft">{words}</span><ul className="mt-3 grid gap-1.5 border-t border-line pt-3">{facts.map(([yes, fact]) => <li key={fact} className={`flex gap-2 ${yes ? '' : 'text-ink-soft'}`}>{yes ? <Check size={19} aria-hidden className="mt-0.5 shrink-0 text-good" /> : <X size={19} aria-hidden className="mt-0.5 shrink-0 text-ink-soft" />}{fact}</li>)}</ul></label>)}</div></fieldset>
            <Notice>No offer here is a contract, whichever kind you choose. Nobody has to buy or sell until both have signed one.</Notice>
        </div>
    );
}

function Team({ data, set, errors, agent, team }: { data: Data; set: Set; errors: Record<string, string>; agent: string | null; team: Record<string, string> }) {
    const people = Object.entries(team);
    const wrong = Object.entries(errors).find(([key]) => key.startsWith('helpers'))?.[1];
    return (
        <div className="grid gap-5">
            {agent && <div className="flex items-center justify-between gap-3 rounded-card border border-line p-4"><span><strong className="block">{agent}</strong><span className="text-ink-soft">Agent of this home. Gets every offer.</span></span><Badge tone="good">Main</Badge></div>}
            {people.length === 0 ? <p className="text-ink-soft">Nobody else works in this agency on SRE yet. An agency owner adds people under Team.</p> : <fieldset><legend className="mb-1 font-semibold">Who helps with the offers?</legend><p className="mb-3 text-ink-soft">Up to three. They see and answer the offers of this home, and of no other home that is not theirs.</p><div className="grid gap-2 sm:grid-cols-2">{people.map(([id, name]) => { const on = data.helpers.includes(Number(id)); return <label key={id} className={`flex min-h-13 cursor-pointer items-center gap-3 rounded-control border px-4 ${on ? 'border-action bg-action-soft' : 'border-line-strong'}`}><input type="checkbox" checked={on} disabled={!on && data.helpers.length >= 3} onChange={(event) => set('helpers', event.target.checked ? [...data.helpers, Number(id)] : data.helpers.filter((one) => one !== Number(id)))} className="size-6 accent-action" />{name}</label>; })}</div></fieldset>}
            {wrong && <p role="alert" className="font-medium text-bad">{wrong}</p>}
        </div>
    );
}

function Conveyancer({ data, set, errors }: { data: Data; set: Set; errors: Record<string, string> }) {
    const box = (key: keyof Legal, label: string, max: number, type = 'text', placeholder?: string) => <TextField label={label} type={type} maxLength={max} placeholder={placeholder} value={data.legal[key]} onChange={(event) => set('legal', { ...data.legal, [key]: event.target.value })} error={errors[`legal.${key}`]} />;
    return (
        <div className="grid gap-4">
            <p className="text-ink-soft">The conveyancer or solicitor of the seller. Only the buyer that the seller chooses gets these details. You can leave it empty and send them later.</p>
            <div className="grid gap-4 sm:grid-cols-2">{box('firm', 'Company', 120, 'text', 'Such as Bay Conveyancing')}{box('name', 'Contact person', 80)}{box('email', 'Email', 190, 'email')}{box('phone', 'Phone', 20, 'tel')}</div>
            {box('address', 'Office address', 200)}{box('reference', 'Their reference', 80, 'text', 'Such as file 2027-114')}
            {data.type === 'serious' && <Notice>Buyers write down their own conveyancer with the offer. You see it beside each offer.</Notice>}
        </div>
    );
}

const nights = [1, 2, 3, 4, 5, 7, 10, 14, 21, 30].map((one) => ({ value: String(one), label: one === 1 ? '1 day' : one % 7 === 0 && one < 22 ? `${one / 7} ${one === 7 ? 'week' : 'weeks'}` : `${one} days` }));

function Times({ data, set, errors, now, zone, late, labels }: { data: Data; set: Set; errors: Record<string, string>; now: string; zone: string; late: number; labels: string[] }) {
    const today = clockDate(now, zone);
    const { options } = data;
    const { starts } = options;
    const change = (more: Partial<Options>) => set('options', { ...options, ...more });
    const at = (key: 'time' | 'startTime', label: string) => <SelectField label={label} options={times} value={data[key]} onChange={(event) => set(key, event.target.value)} error={errors[key]} />;
    return (
        <div className="grid gap-6">
            <fieldset><legend className="mb-2.5 font-semibold">When does it open?</legend><div className="grid gap-2.5 sm:grid-cols-2">{([[false, 'At once', 'When you press the last button.'], [true, 'On a day', 'Buyers see it now, with the time it opens.']] as const).map(([later, label, words]) => <label key={label} className={pick}><input type="radio" name="opens" className="sr-only" checked={(data.startDay !== '') === later} onChange={() => set('startDay', later ? clockDate(new Date(new Date(now).getTime() + 86_400_000).toISOString(), zone) : '')} /><strong>{label}</strong><span className="text-ink-soft">{words}</span></label>)}</div>{data.startDay !== '' && <div className="mt-3 grid grid-cols-2 gap-4"><TextField label="Opens on" type="date" min={today} value={data.startDay} onChange={(event) => set('startDay', event.target.value)} error={errors.startDay} />{at('startTime', 'At')}</div>}</fieldset>
            <fieldset><legend className="mb-2.5 font-semibold">When does it close?</legend><div className="mb-3 grid gap-2.5 sm:grid-cols-2">{([[false, 'On a day', 'You choose the day and time now.'], [true, 'After some offers', 'The countdown starts when enough buyers have offered.']] as const).map(([waits, label, words]) => <label key={label} className={pick}><input type="radio" name="closes" className="sr-only" checked={(starts !== null) === waits} onChange={() => change({ starts: waits ? { offers: 2, days: 3, at: '17:00' } : null })} /><strong>{label}</strong><span className="text-ink-soft">{words}</span></label>)}</div>{starts !== null ? <div className="grid gap-4 sm:grid-cols-3"><SelectField label="Starts after" options={[1, 2, 3, 4, 5, 10].map((one) => ({ value: String(one), label: one === 1 ? '1 offer' : `${one} offers` }))} value={String(starts.offers)} onChange={(event) => change({ starts: { ...starts, offers: Number(event.target.value) } })} error={errors['options.starts.offers']} /><SelectField label="Then runs for" options={nights} value={String(starts.days)} onChange={(event) => change({ starts: { ...starts, days: Number(event.target.value) } })} error={errors['options.starts.days']} /><SelectField label="Closes at" options={times} value={starts.at} onChange={(event) => change({ starts: { ...starts, at: event.target.value } })} /></div> : <div className="grid grid-cols-2 gap-4"><TextField label="Closes on" type="date" required min={today} value={data.day} onChange={(event) => set('day', event.target.value)} error={errors.day} />{at('time', 'At')}</div>}<p className="mt-2 text-ink-soft">By the clock where the home is.</p></fieldset>
            <SelectField label="Words beside the time" options={[...new Set([...labels, ...(options.label ? [options.label] : [])])].map((one) => ({ value: one, label: one }))} value={options.label ?? labels[0]} onChange={(event) => change({ label: event.target.value })} error={errors['options.label']} />
            <Switch on={options.near} set={(on) => change({ near: on })} title="Remind buyers before it closes" words="When 70% of the time is over, and one hour before the end. Also buyers who started and did not send." />
            {data.method !== 'tender' && <><Switch on={data.late} set={(on) => set('late', on)} title={`More time after an offer in the last ${late} minutes`} words="Everyone gets the same extra minutes, so nobody wins by waiting." /><Switch on={data.early} set={(on) => set('early', on)} title="The seller may say yes before it closes" words="Off: every buyer gets the full time." /></>}
            {data.method === 'tender' && <Notice>A tender closes on time, and the seller says yes to nobody before that.</Notice>}
        </div>
    );
}

const Switch = ({ on, set, title, words }: { on: boolean; set: (on: boolean) => void; title: string; words: string }) => <div className="flex items-center justify-between gap-4 rounded-card border border-line p-4"><span><strong className="block">{title}</strong><span className="text-ink-soft">{words}</span></span><Toggle on={on} label={title} onChange={set} /></div>;

function RulesStep({ data, set, errors, conditions, mayShowBest, sees }: { data: Data; set: Set; errors: Record<string, string>; conditions: Record<string, string>; mayShowBest: boolean; sees: Record<string, string> }) {
    const { options } = data;
    const change = (more: Partial<Options>) => set('options', { ...options, ...more });
    const isFull = data.type !== 'interest';
    const isTender = data.method === 'tender';
    const allowed = (key: string) => key === 'clock' || (!isTender && (!prices.includes(key) || (mayShowBest && data.method === 'treaty')));
    const rows = Object.entries(sees).filter(([key]) => allowed(key));
    const flip = (who: 'buyers' | 'public', key: string) => change({ [who]: options[who].includes(key) ? options[who].filter((one) => one !== key) : [...options[who], key] });
    const isFixed = options.deposit !== null;
    return (
        <div className="grid gap-6">
            <section aria-label="Who sees what"><h3 className="font-semibold">Who sees what?</h3><p className="mb-2.5 text-ink-soft">Nobody ever sees a name.{isTender ? ' A tender is sealed, so only the countdown can be shown.' : !mayShowBest ? ' In this state the prices of others stay hidden.' : ''}</p>
                <table className="w-full"><thead><tr className="text-sm text-ink-soft"><th scope="col" className="py-2 text-left font-medium"><span className="sr-only">What</span></th><th scope="col" className="w-24 px-1 py-2 font-medium sm:w-36">Buyers who offered</th><th scope="col" className="w-24 px-1 py-2 font-medium sm:w-36">Everyone</th></tr></thead>
                    <tbody>{rows.map(([key, label]) => <tr key={key} className="border-t border-line"><th scope="row" className="py-1.5 text-left font-medium">{label}</th>{(['buyers', 'public'] as const).map((who) => <td key={who} className="text-center">{key === 'rank' && who === 'public' ? <span className="text-ink-soft">–</span> : <span className="inline-block"><Toggle on={options[who].includes(key)} label={`${label}: ${who === 'buyers' ? 'buyers who offered' : 'everyone'}`} onChange={() => flip(who, key)} /></span>}</td>)}</tr>)}</tbody></table>
                {errors.shows && <p role="alert" className="mt-2 font-medium text-bad">{errors.shows}</p>}</section>
            {!isTender && options.buyers.some((one) => one !== 'clock') && <Switch on={data.tells} set={(on) => set('tells', on)} title="Tell buyers when a new offer comes" words="They hear it in SRE, and by email or text when they chose that. Never the name, and no price unless you show it." />}
            {isFull && <Switch on={options.firm} set={(on) => change({ firm: on })} title="Only offers with no conditions" words="Buyers are not asked about a loan or a building check. Good when the seller wants a sure sale." />}
            {isFull && !options.firm && <fieldset><legend className="mb-1 font-semibold">Which conditions does the seller take?</legend><p className="mb-2.5 text-ink-soft">None ticked: only offers with no conditions.</p><div className="grid gap-2 sm:grid-cols-3">{Object.entries(conditions).map(([key, label]) => <label key={key} className={`flex min-h-13 cursor-pointer items-center gap-3 rounded-control border px-4 ${data.conditions.includes(key) ? 'border-action bg-action-soft' : 'border-line-strong'}`}><input type="checkbox" checked={data.conditions.includes(key)} onChange={(event) => set('conditions', event.target.checked ? [...data.conditions, key] : data.conditions.filter((one) => one !== key))} className="size-6 accent-action" />{label}</label>)}</div></fieldset>}
            <div className="grid gap-4 sm:grid-cols-2">
                <div><div className="mb-3"><Chips asks label="Deposit the seller wants" items={[{ key: 'percent', label: 'A percentage' }, { key: 'sum', label: 'A sum in dollars' }]} value={isFixed ? 'sum' : 'percent'} onChange={(key) => change({ deposit: key === 'sum' ? 50000 : null })} /></div>{isFixed ? <TextField label="Deposit ($)" inputMode="numeric" required value={options.deposit ? formatNumber(options.deposit) : ''} onChange={(event) => change({ deposit: Number(event.target.value.replace(/\D/g, '').slice(0, 9)) })} error={errors['options.deposit']} /> : <TextField label="Deposit (%)" inputMode="numeric" required value={data.deposit} onChange={(event) => set('deposit', event.target.value.replace(/\D/g, '').slice(0, 2))} error={errors.deposit} />}</div>
                <div className="sm:self-end"><SelectField label="Settle in" options={[30, 45, 60, 90, 120].map((one) => ({ value: String(one), label: `${one} days` }))} value={data.days} onChange={(event) => set('days', event.target.value)} error={errors.days} /></div>
            </div>
            {data.type === 'intent' && <Switch on={data.id} set={(on) => set('id', on)} title="Ask for ID" words="Only the agent and the seller can open it, and it is deleted later." />}
            <TextArea label="A note to every buyer" rows={2} maxLength={300} placeholder="Such as The seller would like to stay until March" value={data.note} onChange={(event) => set('note', event.target.value)} error={errors.note} />
        </div>
    );
}

/** Which plan this home gets. A free one runs at once, the others are paid first. */
function PickPlan({ home, plans, pass, save }: { home: number; plans: PlanOne[]; pass: Props['pass']; save: (then?: () => void) => void }) {
    const [busy, setBusy] = useState<number | null>(null);
    const [problem, setProblem] = useState<string>();
    if (pass) return <Notice tone="good"><strong className="block">{pass.name}</strong>This home can take offers until {formatDay(pass.until)}.</Notice>;
    if (plans.length === 0) return null;
    const choose = (id: number) => { setBusy(id); setProblem(undefined); save(() => router.post(`/offers/setup/${home}/plan`, { plan: id }, { preserveScroll: true, preserveState: true, onError: (wrong) => setProblem(Object.values(wrong)[0]), onFinish: () => setBusy(null) })); };
    return <section aria-label="Choose a plan"><h3 className="mb-2.5 font-semibold">Choose a plan for this home</h3>{problem && <div role="alert" className="mb-3"><Notice tone="bad">{problem}</Notice></div>}<ul className={`grid gap-3 ${plans.length > 1 ? 'md:grid-cols-2' : ''} ${plans.length > 2 ? 'xl:grid-cols-3' : ''}`}>{plans.map((one) => <li key={one.id} className="flex flex-col rounded-card border-2 border-line p-4"><strong className="text-lg">{one.name}</strong>{one.summary && <span className="text-ink-soft">{one.summary}</span>}<p className="my-2 text-2xl font-bold">{one.price === 0 ? 'Free' : formatMoney(one.price)}{one.price > 0 && <span className="text-base font-normal text-ink-soft"> with GST</span>}</p><ul className="mb-4 grid gap-1.5"><li className="flex gap-2"><Check size={19} aria-hidden className="mt-0.5 shrink-0 text-good" />Runs for {one.days} days</li>{one.points.map((point) => <li key={point} className="flex gap-2"><Check size={19} aria-hidden className="mt-0.5 shrink-0 text-good" />{point}</li>)}</ul><Button className="mt-auto w-full" busy={busy === one.id} disabled={busy !== null} onClick={() => choose(one.id)}>{one.price === 0 ? `Use ${one.name}` : `Pay ${formatMoney(one.price)}`}</Button></li>)}</ul></section>;
}

function Preview({ data, home, conditions, team, agent, go, sees, plans, pass, save }: { sees: Record<string, string>; plans: PlanOne[]; pass: Props['pass']; save: (then?: () => void) => void; data: Data; now: string; home: Home; conditions: Record<string, string>; team: Record<string, string>; agent: string | null; go: (step: number) => void }) {
    // These are words of the clock at the home, so no time zone may move them.
    const day = (date: string, time: string) => `${clockShortDay(`${date}T12:00:00Z`, 'UTC')}, ${times.find((one) => one.value === time)?.label ?? time}`;
    const isTender = data.method === 'tender';
    const list = (keys: string[]) => Object.keys(sees).filter((key) => keys.includes(key) && (key === 'clock' || !isTender)).map((key) => sees[key]).join(', ') || 'Nothing of the others';
    const waits = data.options.starts;
    const label = data.options.label ?? 'Offers close';
    const closes = waits ? `${waits.days} ${waits.days === 1 ? 'day' : 'days'} after ${waits.offers === 1 ? 'the first offer' : `offer number ${waits.offers}`}` : data.day ? day(data.day, data.time) : 'Choose a day';
    const people = [agent, ...data.helpers.map((id) => team[id])].filter(Boolean).join(', ');
    const rows: [string, string, number][] = [
        ['Way to sell', `${methods.find(([key]) => key === data.method)?.[1]}, ${kinds.find(([key]) => key === data.type)?.[1].toLowerCase()}`, 0], ['Sales team', people || 'You', 1], ['Conveyancer', [data.legal.firm, data.legal.name].filter(Boolean).join(', ') || 'Not added yet', 2],
        ['Buyers who offered see', list(data.options.buyers), 4], ['Everyone sees', list(data.options.public), 4], ['Terms', `${data.options.deposit === null ? `${data.deposit || 0}%` : formatMoney(data.options.deposit * 100)} deposit, ${data.days} days`, 4], ['Conditions', data.type === 'interest' ? 'Not asked' : data.options.firm ? 'None taken' : data.conditions.map((key) => conditions[key]).join(', ') || 'None taken', 4], ['ID', data.type === 'serious' || (data.type === 'intent' && data.id) ? 'Needed' : 'Not needed', 4],
    ];
    const line: [string, string][] = [['Opens', data.startDay ? day(data.startDay, data.startTime) : 'At once'], ['Closes', closes], ['The seller chooses', !isTender && data.early ? 'Any time, also before it closes' : 'After it closes'], ['Contract', 'Sent to the chosen buyer'], ['Settlement', `${data.days} days after signing`]];
    return (
        <div className="grid gap-6">
            <PickPlan home={home.id} {...{ plans, pass, save }} />
            <div className="grid gap-5 xl:grid-cols-2">
                <section><h3 className="mb-2.5 font-semibold">What a buyer sees on the page of the home</h3><div className="overflow-hidden rounded-card border border-line">{home.photo && <img src={home.photo} alt="" className="h-40 w-full object-cover" />}<div className="p-4"><p className="font-bold">{home.address}</p><p className="mb-3">{home.price}</p><div className="grid gap-2 rounded-card border border-action bg-action-soft p-4 text-center"><p><strong className="block text-lg tabular-nums">{data.startDay ? `Offers open ${day(data.startDay, data.startTime)}` : waits ? `The countdown starts after ${waits.offers} ${waits.offers === 1 ? 'offer' : 'offers'}` : data.options.public.includes('clock') ? `${label} in 6 days 23:59:59` : `${label} ${closes}`}</strong>{!isTender && data.options.public.includes('count') && 'No offers yet'}</p><span aria-hidden className="flex min-h-12 items-center justify-center rounded-control bg-action px-5 font-semibold text-white">{data.type === 'interest' ? 'I am interested' : 'Make an offer'}</span></div>{data.note && <p className="mt-3 rounded-control bg-canvas px-4 py-3"><strong className="font-semibold">From the seller: </strong>{data.note}</p>}</div></div></section>
                <section><h3 className="mb-2.5 font-semibold">What happens when</h3><ol className="ml-2.5 border-l-2 border-line">{line.map(([title, words]) => <li key={title} className="relative pb-4 pl-6 last:pb-0"><span aria-hidden className="absolute top-1.5 -left-[7px] size-3 rounded-pill bg-action" /><strong className="block">{title}</strong><span className="text-ink-soft">{words}</span></li>)}</ol></section>
            </div>
            <dl>{rows.map(([label, value, step]) => <div key={label} className="flex min-h-12 flex-wrap items-center justify-between gap-x-4 border-t border-line py-2"><dt className="text-ink-soft">{label}</dt><dd className="flex items-center gap-3 text-right"><span className="font-medium">{value}</span><button type="button" aria-label={`Change ${label.toLowerCase()}`} onClick={() => go(step)} className="min-h-11 font-semibold text-action-dark hover:underline">Change</button></dd></div>)}</dl>
            <Notice><span className="flex gap-2.5"><ShieldCheck size={20} aria-hidden className="mt-0.5 shrink-0" />The rules cannot change after it opens. You can only give more time, to everyone at once. That keeps it fair, and it is in the record.</span></Notice>
        </div>
    );
}
