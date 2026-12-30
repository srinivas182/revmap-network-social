import { useEffect, useRef, type ReactNode } from 'react';
import { clockDate } from '@/lib/clock';
import { formatNumber } from '@/lib/format';
import { Badge, Notice } from '@/ui/card';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { Check, CircleAlert, Lock, X } from '@/ui/icons';
import { TextArea } from '@/ui/text-area';
import { SmallTitle } from './campaign-frame';
import { TimeBoxes, type Legal as SavedLegal } from './parts';

export type Legal = { firm: string; name: string; email: string; phone: string; address: string; reference: string };
export type Starts = { offers: number; days: number; at: string; who?: 'offers' | 'buyers' };
export type Options = { buyers: string[]; public: string[]; label: string | null; starts: Starts | null; firm: boolean; deposit: number | null; near: boolean; hour: boolean; endless: boolean; after: boolean; take: boolean; run: number | null };
export type Data = { options: Options; method: string; type: string; helpers: number[]; legal: Legal; startDay: string; startTime: string; clock: boolean; tells: boolean; day: string; time: string; late: boolean; early: boolean; shows: 'none' | 'count' | 'best'; id: boolean; deposit: string; days: string; conditions: string[]; note: string };
export type SetData = <Key extends keyof Data>(key: Key, value: Data[Key]) => void;
export type Errors = Record<string, string>;
type Step = { data: Data; set: SetData; errors: Errors };

export const times = Array.from({ length: 27 }, (_, at) => { const hour = 8 + Math.floor(at / 2); return { value: `${String(hour).padStart(2, '0')}:${at % 2 ? '30' : '00'}`, label: `${hour > 12 ? hour - 12 : hour}:${at % 2 ? '30' : '00'} ${hour < 12 ? 'am' : 'pm'}` }; });
export const methods: [string, string, string][] = [['treaty', 'Private treaty', 'A price, and private talks. The usual way for a house.'], ['tender', 'Tender', 'Sealed offers until a day. Nobody sees the others.'], ['interest', 'Expression of interest', 'First see who wants it, and at what price.']];
export const kinds: [string, string, string, [boolean, string][]][] = [
    ['interest', 'Express interest', 'The easiest. Buyers answer in a minute.', [[true, 'A price and a few words'], [false, 'No ID'], [false, 'No terms']]],
    ['intent', 'Show intent', 'A full offer, from people we know.', [[true, 'Price, deposit, days and conditions'], [true, 'ID, when you ask for it'], [false, 'No conveyancer needed']]],
    ['serious', 'Serious buyers', 'From buyers who are ready to sign.', [[true, 'Price, deposit, days and conditions'], [true, 'ID, always'], [true, 'Their conveyancer or solicitor']]],
];
export const noLegal: Legal = { firm: '', name: '', email: '', phone: '', address: '', reference: '' };
const usual: Options = { buyers: ['count', 'clock'], public: ['count', 'clock'], label: null, starts: null, firm: false, deposit: null, near: true, hour: true, endless: false, after: false, take: true, run: null };
/** Prices of others are shown only where the state allows it, and never with sealed offers. */
const prices = ['rank', 'best', 'values'];
const pick = 'flex cursor-pointer flex-col rounded-card border-2 border-line p-4 has-checked:border-action has-checked:bg-action-soft has-disabled:cursor-default has-focus-visible:outline-3 has-focus-visible:outline-action';

export function startData(saved: Partial<Record<keyof Data, unknown>> | null, now: string, zone: string, team: string[]): Data {
    const old = (saved ?? {}) as Partial<Data>;
    const text = (value: unknown, first: string) => (value === null || value === undefined ? first : String(value));
    const options = { ...usual, ...(old.options ?? {}) };
    // A new campaign runs for one week. An older draft keeps its day.
    if (old.options?.run === undefined && !old.day) options.run = 7;
    return {
        options, method: text(old.method, 'treaty'), type: text(old.type, 'intent'), helpers: (old.helpers ?? []).filter((id) => team.includes(String(id))), legal: { ...noLegal, ...Object.fromEntries(Object.entries(old.legal ?? {}).map(([key, value]) => [key, value ?? ''])) }, startDay: text(old.startDay, ''), startTime: text(old.startTime, '09:00'), clock: !options.endless, tells: old.tells ?? true,
        day: text(old.day, clockDate(new Date(new Date(now).getTime() + 7 * 86_400_000).toISOString(), zone)), time: text(old.time, '17:00'), late: old.late ?? true, early: old.early ?? true, shows: old.shows ?? 'count', id: old.id ?? true, deposit: text(old.deposit, '10'), days: text(old.days, '60'), conditions: old.conditions ?? ['finance', 'building', 'pest'], note: text(old.note, ''),
    };
}
/** Empty boxes are not sent, so a half-filled step can be kept. */
export const toSend = (data: Data) => ({ ...data, startDay: data.startDay || null, startTime: data.startDay ? data.startTime : null, day: data.options.run !== null || data.options.endless || data.options.starts !== null ? null : data.day || null, note: data.note || null, deposit: data.deposit === '' ? null : Number(data.deposit), days: Number(data.days), legal: Object.fromEntries(Object.entries(data.legal).map(([key, value]) => [key, value || null])) });

export const Switch = ({ on, set, title, words }: { on: boolean; set: (on: boolean) => void; title: string; words: string }) => <div className="flex items-center justify-between gap-4 rounded-card border border-line p-4"><span><strong className="block">{title}</strong><span className="text-ink-soft">{words}</span></span><Toggle on={on} label={title} onChange={set} /></div>;

export function SaleMethod({ data, set }: Step) {
    return (
        <div className="grid gap-6">
            <fieldset><legend className="mb-2.5 font-semibold">How is this property sold?</legend><div className="grid gap-3 md:grid-cols-3">{methods.map(([key, label, words]) => <label key={key} className={pick}><input type="radio" name="method" className="sr-only" checked={data.method === key} onChange={() => set('method', key)} /><strong>{label}</strong><span className="text-ink-soft">{words}</span></label>)}</div></fieldset>
            <fieldset><legend className="mb-2.5 font-semibold">Offer type: how much does a buyer give?</legend><div className="grid gap-3 md:grid-cols-3">{kinds.map(([key, label, words, facts]) => <label key={key} className={pick}><input type="radio" name="type" className="sr-only" checked={data.type === key} onChange={() => set('type', key)} /><span className="flex flex-wrap items-center gap-2"><strong>{label}</strong>{key === 'serious' && <Badge tone="info">We recommend this</Badge>}</span><span className="text-ink-soft">{words}</span><ul className="mt-3 grid gap-1.5 border-t border-line pt-3">{facts.map(([yes, fact]) => <li key={fact} className={`flex gap-2 ${yes ? '' : 'text-ink-soft'}`}>{yes ? <Check size={19} aria-hidden className="mt-0.5 shrink-0 text-good" /> : <X size={19} aria-hidden className="mt-0.5 shrink-0 text-ink-soft" />}{fact}</li>)}</ul></label>)}</div></fieldset>
            <Notice>No offer here is a contract, whichever kind you choose. Nobody has to buy or sell until both have signed one.</Notice>
        </div>
    );
}

export function SalesTeam({ data, set, errors, agents, team }: Step & { agents: string[]; team: Record<string, string> }) {
    const people = Object.entries(team);
    const wrong = Object.entries(errors).find(([key]) => key.startsWith('helpers'))?.[1];
    const places = ['Primary', 'Second agent', 'Third agent', 'Fourth agent'];
    return (
        <div className="grid gap-5">
            <section aria-label="Agents of this property"><h3 className="mb-2.5 font-semibold">Agents of this property</h3><ul className="grid gap-2">{agents.map((name, at) => <li key={name + at} className="flex items-center justify-between gap-3 rounded-card border border-line px-4 py-3"><span><strong className="block">{name}</strong><span className="text-ink-soft">{at === 0 ? 'Gets every offer first' : 'Sees and answers the offers too'}</span></span><Badge tone={at === 0 ? 'good' : 'plain'}>{places[at]}</Badge></li>)}</ul><p className="mt-2 text-ink-soft">You change the agents and their order in the listing.</p></section>
            <fieldset><legend className="mb-1 font-semibold">Who helps with the offers?</legend>{people.length === 0 ? <p className="text-ink-soft">Your agency has no office staff on SRE yet. The agency owner adds them under Team.</p> : <><p className="mb-3 text-ink-soft">The office staff of your agency. Up to three. They see and answer the offers of this property only.</p><div className="grid gap-2 sm:grid-cols-2">{people.map(([id, name]) => { const on = data.helpers.includes(Number(id)); return <label key={id} className={`flex min-h-13 cursor-pointer items-center gap-3 rounded-control border px-4 ${on ? 'border-action bg-action-soft' : 'border-line-strong'}`}><input type="checkbox" checked={on} disabled={!on && data.helpers.length >= 3} onChange={(event) => set('helpers', event.target.checked ? [...data.helpers, Number(id)] : data.helpers.filter((one) => one !== Number(id)))} className="size-6 accent-action" />{name}</label>; })}</div></>}</fieldset>
            {wrong && <p role="alert" className="font-medium text-bad">{wrong}</p>}
        </div>
    );
}

/** What is still missing before the next step. */
export const legalGaps = (legal: Legal): Errors => Object.fromEntries(([['firm', 'Type the company name.'], ['name', 'Type the contact name.'], ['email', 'Type the email.'], ['phone', 'Type the phone number.']] as const).filter(([key]) => legal[key].trim() === '').map(([key, words]) => [`legal.${key}`, words]));

export function LegalContacts({ data, set, errors, buyer = null }: Step & { buyer?: SavedLegal | null }) {
    const box = (key: keyof Legal, label: string, max: number, type = 'text', required = true, placeholder?: string) => <TextField label={label} type={type} required={required} maxLength={max} placeholder={placeholder} value={data.legal[key]} onChange={(event) => set('legal', { ...data.legal, [key]: event.target.value })} error={errors[`legal.${key}`]} />;
    const theirs = (label: string, value?: string) => <TextField label={label} disabled value={value ?? ''} onChange={() => undefined} placeholder="Comes by itself" />;
    return (
        <div className="grid gap-6 xl:grid-cols-2">
            <section aria-label="Vendor’s conveyancer / solicitor" className="grid content-start gap-4"><SmallTitle>Vendor’s conveyancer / solicitor</SmallTitle>{box('firm', 'Company name', 120, 'text', true, 'Such as Bay Conveyancing')}{box('name', 'Contact name', 80)}{box('email', 'Email', 190, 'email')}{box('phone', 'Phone', 20, 'tel')}{box('address', 'Office address', 200, 'text', false)}{box('reference', 'Reference', 80, 'text', false, 'Such as file 2027-114')}</section>
            <section aria-label="Buyer’s conveyancer / solicitor" className="grid content-start gap-4"><SmallTitle>Buyer’s conveyancer / solicitor</SmallTitle>{theirs('Company name', buyer?.firm)}{theirs('Contact name', buyer?.name)}{theirs('Email', buyer?.email)}{theirs('Phone', buyer?.phone)}{theirs('Office address', buyer ? [buyer.address, buyer.street, buyer.suburb, buyer.state, buyer.postcode].filter(Boolean).join(', ') : undefined)}{theirs('Reference', buyer?.reference)}<p className="text-sm text-ink-soft">{buyer ? 'From the offer of the winner.' : 'These come from the winner, after you select one. Only the winner gets the details of your side.'}</p></section>
        </div>
    );
}

export const tabs = ['Notifications', 'Countdown', 'Visibility', 'Unconditional', 'Requirements'] as const;
export type DetailsTab = (typeof tabs)[number];
/** Which tab holds the box with this error. */
export const tabOf = (key: string): DetailsTab => (key === 'tells' ? 'Notifications' : ['day', 'time', 'startDay', 'startTime'].includes(key) || /^options\.(starts|label|run|near|hour|endless|after)/.test(key) ? 'Countdown' : key === 'shows' || /^options\.(buyers|public)/.test(key) ? 'Visibility' : key === 'options.firm' || key.startsWith('conditions') ? 'Unconditional' : 'Requirements');

export function TabRow({ value, onChange, open = tabs.length - 1 }: { value: DetailsTab; onChange: (tab: DetailsTab) => void; open?: number }) {
    const row = useRef<HTMLDivElement>(null);
    // On a phone the tab of now moves into sight.
    useEffect(() => { const one = row.current?.children[tabs.indexOf(value)] as HTMLElement | undefined; if (one && row.current) row.current.scrollTo({ left: one.offsetLeft - 16, behavior: 'smooth' }); }, [value]);
    return <div ref={row} role="tablist" aria-label="Offer details" className="relative mb-6 flex gap-2 overflow-x-auto border-b border-line pb-3">{tabs.map((one, at) => <button key={one} type="button" role="tab" aria-selected={one === value} disabled={at > open} onClick={() => onChange(one)} className={`min-h-11 shrink-0 rounded-control border px-4 font-medium disabled:opacity-50 ${one === value ? 'border-action bg-action text-white' : 'border-line bg-canvas hover:border-line-strong'}`}>{one}</button>)}</div>;
}

type Details = Step & { tab: DetailsTab; now: string; zone: string; address: string; agency: string; late: number; labels: string[]; conditions: Record<string, string>; mayShowBest: boolean; sees: Record<string, string>; launch?: ReactNode };

export function OfferDetails(props: Details) {
    const { tab } = props;
    return tab === 'Notifications' ? <Notifications {...props} /> : tab === 'Countdown' ? <CountdownTab {...props} /> : tab === 'Visibility' ? <Visibility {...props} /> : tab === 'Unconditional' ? <Unconditional {...props} /> : <Requirements {...props} />;
}

export function Notifications({ data, set, address, agency }: Pick<Details, 'data' | 'set' | 'address' | 'agency'>) {
    return (
        <div className="grid gap-4"><SmallTitle>Offer notifications</SmallTitle><p>Tell all buyers of new offers. It keeps them interested, and they can make their own offer better.</p>
            <div className="grid gap-4 md:grid-cols-[1.4fr_1fr] md:items-start"><Switch on={data.tells} set={(on) => set('tells', on)} title="New offer notifications" words="Registered buyers hear it when a new offer comes, or an offer gets better. In SRE, and by SMS or email as they chose." />
                <div className={`rounded-card bg-canvas p-4 ${data.tells ? '' : 'opacity-50'}`}><p className="mb-1 text-sm font-semibold text-ink-soft">What they read</p><p>A new offer for {address} has been submitted. To make or improve your offer, open the link.</p><p className="mt-2">Regards,<br /><strong>{agency}</strong></p></div></div>
            {data.method === 'tender' && <Notice>A tender is sealed, so nobody hears of the other offers.</Notice>}
        </div>
    );
}

const runs = [[1, '1 day'], [2, '2 days'], [3, '3 days'], [5, '5 days'], [7, '1 week'], [14, '2 weeks'], [30, '30 days']] as const;

function CountdownTab({ data, set, errors, now, zone, late, labels }: Details) {
    const today = clockDate(now, zone);
    const { options } = data;
    const { starts } = options;
    const on = !options.endless;
    const change = (more: Partial<Options>) => set('options', { ...options, ...more });
    const known = starts !== null && [2, 4].includes(starts.offers);
    const trigger = starts !== null ? `${starts.who === 'buyers' ? 'b' : 'o'}${known ? starts.offers : 'n'}` : data.startDay !== '' ? 'date' : 'now';
    const choose = (key: string) => {
        if (key === 'now' || key === 'date') { set('options', { ...options, starts: null, run: options.run ?? starts?.days ?? 7 }); set('startDay', key === 'date' ? clockDate(new Date(new Date(now).getTime() + 86_400_000).toISOString(), zone) : ''); return; }
        const count = Number(key.slice(1)) || (key.endsWith('n') ? 3 : 2);
        set('startDay', ''); set('options', { ...options, starts: { offers: count, days: options.run ?? starts?.days ?? 7, at: data.time, who: key.startsWith('b') ? 'buyers' : 'offers' } });
    };
    const label = options.label ?? labels[0] ?? '';
    const isOwn = !labels.includes(label);
    const time = (key: 'time' | 'startTime', title: string) => <SelectField label={title} options={times} value={data[key]} onChange={(event) => { set(key, event.target.value); if (key === 'time' && starts) change({ starts: { ...starts, at: event.target.value } }); }} error={errors[key]} />;
    return (
        <div className="grid gap-6">
            <SmallTitle>Countdown timer</SmallTitle>
            <div className="grid gap-4 md:grid-cols-[1.2fr_1fr] md:items-center"><Switch on={on} set={(yes) => change({ endless: !yes, ...(yes ? {} : { starts: null }) })} title="Countdown timer" words="A deadline brings more buyers. Off: the campaign goes on until you select a winner." /><TimeBoxes left={!on || starts ? 0 : options.run ? options.run * 86_400_000 : Math.max(0, new Date(`${data.day}T${data.time}:00`).getTime() - new Date(now).getTime())} note={!on ? 'No countdown' : starts ? 'Waiting to start' : options.run ? 'Starts with the campaign' : 'Until the day you choose'} /></div>
            {on && <>
                <div className="grid gap-4"><SmallTitle>Scheduling</SmallTitle><p>Choose when the timer starts.</p><div className="grid gap-4 sm:grid-cols-2"><SelectField label="Start" value={trigger} onChange={(event) => choose(event.target.value)} options={[['now', 'On campaign start'], ['b2', 'After 2 registered buyers'], ['b4', 'After 4 registered buyers'], ['o2', 'After 2 offers'], ['o4', 'After 4 offers'], ['bn', 'After specific no. registered buyers'], ['on', 'After specific no. offers'], ['date', 'On specific date']].map(([value = '', word = '']) => ({ value, label: word }))} />
                    {starts !== null && !known && <TextField label={starts.who === 'buyers' ? 'Number of registered buyers' : 'Number of offers'} type="number" min={1} max={50} required value={String(starts.offers)} onChange={(event) => change({ starts: { ...starts, offers: Math.max(1, Math.min(50, Number(event.target.value) || 1)) } })} error={errors['options.starts.offers']} />}
                    {data.startDay !== '' && <div className="grid grid-cols-2 gap-4"><TextField label="Offers open on" type="date" min={today} value={data.startDay} onChange={(event) => set('startDay', event.target.value)} error={errors.startDay} />{time('startTime', 'At')}</div>}</div></div>
                <div className="grid gap-4"><SmallTitle>Set duration</SmallTitle><p>A set time limit, by the clock where the property is.</p><div className="grid gap-4 sm:grid-cols-2"><SelectField label="Duration" value={starts ? String(starts.days) : options.run === null ? 'date' : String(options.run)} onChange={(event) => (starts ? change({ starts: { ...starts, days: Number(event.target.value) } }) : change({ run: event.target.value === 'date' ? null : Number(event.target.value) }))} options={[...runs.map(([value, word]) => ({ value: String(value), label: word })), ...(starts ? [] : [{ value: 'date', label: 'Specific date' }])]} />{time('time', 'End time')}{!starts && options.run === null && <TextField label="End date" type="date" required min={today} value={data.day} onChange={(event) => set('day', event.target.value)} error={errors.day} />}</div>{errors.day && options.run !== null && <p role="alert" className="font-medium text-bad">{errors.day}</p>}
                    <div className="grid gap-2.5"><Switch on={options.near} set={(yes) => change({ near: yes })} title="Send SMS to buyers when timer hits 70%" words="Also buyers who started an offer and did not send it." /><Switch on={options.hour} set={(yes) => change({ hour: yes })} title="Send SMS 1h before deadline" words="The last call, to every registered buyer." /><Switch on={options.after} set={(yes) => change({ after: yes })} title="Allow offers after timer ends" words="Buyers can still offer until you select a winner." />
                        {data.method !== 'tender' && <><Switch on={data.late} set={(yes) => set('late', yes)} title={`${late} more minutes after a late offer`} words={`An offer in the last ${late} minutes gives everyone the same extra time.`} /><Switch on={data.early} set={(yes) => set('early', yes)} title="A winner may be selected before the timer ends" words="Off: every buyer gets the full time." /></>}</div></div>
                <div className="grid gap-4"><SmallTitle>Create a timer label</SmallTitle><p>The words that buyers read beside the timer.</p><div className="grid gap-4 sm:grid-cols-2"><SelectField label="Label" value={isOwn ? 'own' : label} onChange={(event) => change({ label: event.target.value === 'own' ? 'My offer day' : event.target.value })} options={[{ value: 'own', label: 'Custom' }, ...labels.map((one) => ({ value: one, label: one }))]} />{isOwn && <TextField label="Your own words" required maxLength={40} value={label} onChange={(event) => change({ label: event.target.value })} error={errors['options.label']} />}</div></div>
            </>}
            {data.method === 'tender' && <Notice>A tender closes on time, and nobody is selected before that.</Notice>}
        </div>
    );
}

const seeWords: Record<string, string> = { count: 'The total of registered buyers.', rank: 'All offers in order of price, from high to low.', best: 'The highest offer now.', values: 'All amounts, without names.', firm: 'How many offers have no conditions.', clock: 'The end date and time of the campaign.' };

function Visibility({ data, set, errors, mayShowBest, sees }: Details) {
    const { options } = data;
    const isTender = data.method === 'tender';
    const allowed = (key: string) => key === 'clock' || (!isTender && (!prices.includes(key) || (mayShowBest && data.method === 'treaty')));
    const rows = Object.entries(sees);
    const change = (who: 'buyers' | 'public', list: string[]) => set('options', { ...options, [who]: list });
    const open = rows.map(([key]) => key).filter(allowed);
    const all = (who: 'buyers' | 'public') => open.every((key) => options[who].includes(key));
    const why = isTender ? 'Stays hidden: a tender is sealed.' : !mayShowBest ? 'Stays hidden: SRE does not show prices of other buyers in this state.' : 'Stays hidden with an expression of interest. Choose Private treaty in step 1 to show it.';
    const tick = 'size-6 accent-action disabled:opacity-40';
    return (
        <div className="grid gap-4"><SmallTitle>Offer visibility</SmallTitle><p>Choose what buyers and everyone else see. Nobody ever sees a name.</p>
            <table className="w-full"><thead><tr className="border-b border-line-strong"><th scope="col" className="py-3 text-left font-semibold">Level of visibility</th>{([['buyers', 'Buyers'], ['public', 'Public / Online']] as const).map(([who, word]) => <th key={who} scope="col" className="w-22 px-1 py-3 text-center font-semibold sm:w-36"><label className="inline-flex min-h-11 cursor-pointer items-center gap-2 max-sm:flex-col max-sm:gap-1"><input type="checkbox" className={tick} checked={all(who)} aria-label={`${word}: all of them`} onChange={() => change(who, all(who) ? [] : open)} />{word}</label></th>)}</tr></thead>
                <tbody>{rows.map(([key, label]) => <tr key={key} className={`border-b border-line ${allowed(key) ? '' : 'text-ink-soft'}`}><th scope="row" className="py-3 text-left font-normal"><strong className="block font-semibold">{label}</strong><span className="text-sm text-ink-soft">{allowed(key) ? seeWords[key] : why}</span></th>{(['buyers', 'public'] as const).map((who) => <td key={who} className="text-center">{!allowed(key) ? <span className="inline-grid size-11 place-items-center text-ink-soft"><Lock size={19} aria-hidden /><span className="sr-only">Stays hidden</span></span> : <label className="inline-grid size-11 cursor-pointer place-items-center"><input type="checkbox" className={tick} disabled={!allowed(key)} checked={allowed(key) && options[who].includes(key)} aria-label={`${label}: ${who === 'buyers' ? 'buyers' : 'public'}`} onChange={() => change(who, options[who].includes(key) ? options[who].filter((one) => one !== key) : [...options[who], key])} /></label>}</td>)}</tr>)}</tbody></table>
            {isTender ? <Notice>A tender is sealed, so only the countdown can be shown.</Notice> : !mayShowBest ? <Notice>In this state the prices of other buyers stay hidden. SRE sets this for each state.</Notice> : data.method === 'interest' && <Notice>With an expression of interest the prices stay hidden.</Notice>}
            {errors.shows && <p role="alert" className="font-medium text-bad">{errors.shows}</p>}
        </div>
    );
}

function Unconditional({ data, set, conditions }: Details) {
    const { options } = data;
    const cannot = ['Subject to finance', 'Subject to building and pest inspection', 'Custom special conditions / clauses'];
    if (data.type === 'interest') return <div className="grid gap-4"><SmallTitle>Unconditional offers only</SmallTitle><Notice>With Express interest a buyer gives a price and a few words. There are no conditions to choose.</Notice></div>;
    return (
        <div className="grid gap-4"><SmallTitle>Unconditional offers only</SmallTitle><p>Choose if buyers can attach conditions to their offer.</p>
            <div className="grid gap-4 md:grid-cols-2 md:items-start"><Switch on={options.firm} set={(on) => set('options', { ...options, firm: on })} title="Only allow unconditional offers" words="On: buyers can submit only offers with no conditions, and do not see the Finance step. Off: you choose below which conditions they may add." /><div className="rounded-card bg-canvas p-4"><p className="mb-2 font-semibold">If enabled, buyers cannot add:</p><ul className="grid gap-2">{cannot.map((one) => <li key={one} className={`flex items-center gap-2.5 ${options.firm ? 'line-through' : ''}`}><CircleAlert size={19} aria-hidden className={options.firm ? 'text-bad' : 'text-ink-soft'} />{one}</li>)}</ul></div></div>
            {!options.firm && <fieldset><legend className="mb-1 font-semibold">Which conditions may a buyer add?</legend><p className="mb-3 text-ink-soft">You take offers with conditions now. A buyer sees only the ones that you tick here, and can add them to the offer. Tick none, and every offer is without conditions, the same as the switch above.</p><div className="grid gap-2 sm:grid-cols-2">{Object.entries(conditions).map(([key, label]) => <label key={key} className={`flex min-h-13 cursor-pointer items-center gap-3 rounded-control border px-4 ${data.conditions.includes(key) ? 'border-action bg-action-soft' : 'border-line-strong'}`}><input type="checkbox" checked={data.conditions.includes(key)} onChange={(event) => set('conditions', event.target.checked ? [...data.conditions, key] : data.conditions.filter((one) => one !== key))} className="size-6 accent-action" />{label}</label>)}</div></fieldset>}
        </div>
    );
}

function Requirements({ data, set, errors, launch }: Details) {
    const { options } = data;
    const change = (more: Partial<Options>) => set('options', { ...options, ...more });
    const isFixed = options.deposit !== null;
    return (
        <div className="grid gap-6">
            <div className="grid gap-4"><SmallTitle>Buyer deposit preference</SmallTitle><p>It helps you to compare the deposits when you look at the offers.</p>
                <fieldset><legend className="mb-1 font-medium">Deposit calculation</legend><div className="flex flex-wrap gap-x-6">{([[false, 'Percentage of the offer price'], [true, 'Fixed amount']] as const).map(([fixed, word]) => <label key={word} className="flex min-h-11 cursor-pointer items-center gap-2.5"><input type="radio" name="deposit" className="size-5 accent-action" checked={isFixed === fixed} onChange={() => change({ deposit: fixed ? 50000 : null })} />{word}</label>)}</div></fieldset>
                <div className="grid gap-4 md:grid-cols-2 md:items-center">{isFixed ? <TextField label="Deposit preference ($)" inputMode="numeric" required value={options.deposit ? formatNumber(options.deposit) : ''} onChange={(event) => change({ deposit: Number(event.target.value.replace(/\D/g, '').slice(0, 9)) })} error={errors['options.deposit']} help="Buyers can change it in their offer" /> : <TextField label="Deposit preference (%)" inputMode="numeric" required value={data.deposit} onChange={(event) => set('deposit', event.target.value.replace(/\D/g, '').slice(0, 2))} error={errors.deposit} help="Buyers can change it in their offer" />}<Notice><strong>Note: </strong>the deposit is only for comparing offers. Nobody pays when they submit an offer online.</Notice></div></div>
            <div className="grid gap-4"><SmallTitle>Buyer requirements</SmallTitle><Switch on={options.take} set={(on) => change({ take: on })} title="Make offers" words="Off: buyers can register, see the documents and get the news of this property, but they cannot place an offer." />
                <div className="grid gap-4 sm:grid-cols-2"><SelectField label="Preferred settlement" options={[30, 45, 60, 90, 120].map((one) => ({ value: String(one), label: `${one} days` }))} value={data.days} onChange={(event) => set('days', event.target.value)} error={errors.days} /></div>
                {data.type === 'intent' && <Switch on={data.id} set={(on) => set('id', on)} title="Ask for proof of identity" words="Only the agent and the seller can open it, and it is deleted later." />}
                <TextArea label="A note to every buyer" rows={2} maxLength={300} placeholder="Such as The seller would like to stay until March" value={data.note} onChange={(event) => set('note', event.target.value)} error={errors.note} /></div>
            {launch}
        </div>
    );
}
