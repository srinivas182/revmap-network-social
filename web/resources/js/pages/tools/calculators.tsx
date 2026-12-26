import { Link } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { formatDay, formatMoney, formatNumber } from '@/lib/format';
import { every, loan } from '@/lib/loan';
import { ButtonLink } from '@/ui/button';
import { LineChart } from '@/ui/charts';
import { SelectField, TextField } from '@/ui/field';
import { SiteShell, wide } from '@/ui/public/site-shell';

type Tab = 'buy' | 'loan' | 'sell';
type Duty = { sum: number; isMost: boolean; notes: string[]; source: string; checked: string };
type Fee = { name: string; now: number; full: number; shared: number | null };
type Props = { tab: Tab; price: number; state: string; states: Record<string, string>; rate: number; fees: Fee[] };
const tabs: [Tab, string][] = [['buy', 'Buying'], ['loan', 'Loan'], ['sell', 'Selling']];
const dollars = (value: number) => `$${formatNumber(Math.round(value))}`;
const digits = (text: string) => Number(text.replace(/\D/g, '').slice(0, 9)) || 0;

/** Asks the server once someone stops typing. */
function useAnswer<Answer>(address: string): Answer | null {
    const [answer, setAnswer] = useState<Answer | null>(null);
    useEffect(() => {
        const stop = new AbortController();
        const timer = setTimeout(() => { fetch(address, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (got) => { if (got.ok) setAnswer((await got.json()) as Answer); }).catch(() => undefined); }, 250);
        return () => { clearTimeout(timer); stop.abort(); };
    }, [address]);
    return answer;
}

export default function Calculators(props: Props) {
    const [tab, setTab] = useState<Tab>(props.tab);
    const [price, setPrice] = useState(props.price);
    const go = (next: Tab) => { setTab(next); window.history.replaceState(window.history.state, '', `/calculators?show=${next}&price=${price}&state=${props.state}`); };
    return (
        <SiteShell title="Calculators">
            <div className="bg-canvas"><div className={`${wide} py-8 text-center md:py-12`}>
                <h1 className="text-3xl font-bold sm:text-5xl">What will it cost?</h1>
                <p className="mx-auto mt-2 max-w-2xl text-lg text-ink-soft">Type a price. Change anything, and the answer follows.</p>
                <div role="tablist" aria-label="Calculators" className="mx-auto mt-6 grid max-w-md grid-cols-3 gap-2">{tabs.map(([key, label]) => <button key={key} type="button" role="tab" id={`tab-${key}`} aria-controls="sums" aria-selected={tab === key} onClick={() => go(key)} className={`min-h-12 rounded-control border font-semibold ${tab === key ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`}>{label}</button>)}</div>
            </div></div>
            <div id="sums" role="tabpanel" aria-labelledby={`tab-${tab}`} className={`${wide} py-8 md:py-12`}>
                {tab === 'buy' && <Buy {...props} price={price} setPrice={setPrice} />}
                {tab === 'loan' && <Repay start={Math.round(price * 0.8)} rate={props.rate} />}
                {tab === 'sell' && <Sell price={price} setPrice={setPrice} first={props.fees} />}
                <p className="mx-auto mt-10 max-w-3xl border-t border-line pt-5 text-center text-ink-soft">General information, not advice about money, tax or law. Ask your bank, a mortgage broker or a conveyancer before you decide.</p>
            </div>
        </SiteShell>
    );
}

const Two = ({ left, right }: { left: ReactNode; right: ReactNode }) => <div className="grid gap-6 lg:grid-cols-[24rem_1fr] lg:items-start lg:gap-10"><div className="space-y-4 rounded-2xl border border-line bg-surface p-5 shadow-sm">{left}</div><div aria-live="polite" className="min-w-0 space-y-5">{right}</div></div>;
const Sum = ({ label, value, note }: { label: string; value: string; note?: string }) => <div className="rounded-2xl bg-[#0b3d91] p-5 text-white sm:p-6"><p className="text-lg">{label}</p><p className="mt-1 text-4xl font-bold tracking-tight sm:text-5xl">{value}</p>{note && <p className="mt-2 text-white/85">{note}</p>}</div>;
const Lines = ({ rows }: { rows: [string, string, boolean?][] }) => <dl className="rounded-2xl border border-line">{rows.map(([label, value, strong]) => <div key={label} className={`flex items-baseline justify-between gap-4 border-t border-line px-5 py-3.5 first:border-0 ${strong ? 'text-lg font-bold' : ''}`}><dt>{label}</dt><dd className="font-semibold tabular-nums">{value}</dd></div>)}</dl>;
const Money = ({ label, value, onChange, help }: { label: string; value: number; onChange: (value: number) => void; help?: string }) => <TextField label={`${label} ($)`} help={help} inputMode="numeric" value={value ? formatNumber(value) : ''} onChange={(event) => onChange(digits(event.target.value))} />;

function Buy({ price, setPrice, state: first, states }: Props & { setPrice: (price: number) => void }) {
    const [state, setState] = useState(first);
    const [who, setWho] = useState('live');
    const [isNew, setNew] = useState(false);
    const [part, setPart] = useState(20);
    const [other, setOther] = useState(3000);
    const duty = useAnswer<Duty>(`/calculators/duty?state=${state}&price=${Math.max(1, price)}&who=${who}&new=${isNew ? 1 : 0}`);
    const deposit = Math.round((price * part) / 100);
    const asksNew = who === 'first' && ['QLD', 'SA'].includes(state);
    return <Two left={<>
        <Money label="Price of the home" value={price} onChange={setPrice} />
        <SelectField label="State" value={state} onChange={(event) => setState(event.target.value)} options={Object.entries(states).map(([value, label]) => ({ value, label }))} />
        <SelectField label="You buy it" value={who} onChange={(event) => setWho(event.target.value)} options={[{ value: 'live', label: 'To live in' }, { value: 'first', label: 'As my first home' }, { value: 'let', label: 'To rent out' }]} />
        {asksNew && <label className="flex min-h-11 items-center gap-3 font-medium"><input type="checkbox" checked={isNew} onChange={(event) => setNew(event.target.checked)} className="size-5 accent-action" />It is a new home</label>}
        <label className="block font-medium">Your deposit: {part}% <span className="font-normal text-ink-soft">({dollars(deposit)})</span><input type="range" min={5} max={60} step={1} value={part} onChange={(event) => setPart(Number(event.target.value))} className="mt-2 h-11 w-full accent-action" /></label>
        <Money label="Other costs" help="Such as a conveyancer and a building check." value={other} onChange={setOther} />
    </>} right={duty === null ? <p className="py-10 text-center text-ink-soft">Working it out.</p> : <>
        <Sum label={`Stamp duty in ${states[state]}`} value={`${duty.isMost ? 'Less than ' : ''}${dollars(duty.sum)}`} note={duty.notes.join(' ') || undefined} />
        <Lines rows={[['Deposit', dollars(deposit)], ['Stamp duty', `${duty.isMost ? 'up to ' : ''}${dollars(duty.sum)}`], ['Other costs', dollars(other)], ['You need about', dollars(deposit + duty.sum + other), true], ['You borrow', dollars(price - deposit)]]} />
        {part < 20 && <p className="rounded-card bg-warn-soft px-5 py-4">With less than 20% most banks add lenders mortgage insurance. It is not in this sum.</p>}
        <p className="text-ink-soft">From the table of {states[state]}, which we read on {formatDay(duty.checked)}. <a href={duty.source} target="_blank" rel="noopener" className="inline-flex min-h-11 items-center font-medium text-action-dark underline">See the official page</a> A buyer from another country pays more.</p>
        <div className="grid gap-3 sm:grid-cols-2"><ButtonLink href={`/search?market=buy&price_to=${price}`}>Homes up to {dollars(price)}</ButtonLink><ButtonLink look="line" href="/agents">Find an agent</ButtonLink></div>
    </>} />;
}

function Repay({ start, rate: usual }: { start: number; rate: number }) {
    const [sum, setSum] = useState(start);
    const [typed, setTyped] = useState(String(usual));
    const [years, setYears] = useState(30);
    const [extra, setExtra] = useState(0);
    const [often, setOften] = useState<keyof typeof every>('month');
    const rate = Math.min(25, Math.max(0, Number(typed.replace(',', '.')) || 0));
    const [words, share] = every[often];
    const usually = loan(sum, rate, years);
    const now = extra > 0 ? loan(sum, rate, years, extra) : usually;
    const high = loan(sum, rate + 3, years);
    const saved = usually.months - now.months;
    const time = (months: number) => [Math.floor(months / 12) > 0 ? `${Math.floor(months / 12)} ${Math.floor(months / 12) === 1 ? 'year' : 'years'}` : '', months % 12 > 0 ? `${months % 12} ${months % 12 === 1 ? 'month' : 'months'}` : ''].filter(Boolean).join(' and ');
    const last = Math.max(usually.owed.length, now.owed.length);
    return <Two left={<>
        <Money label="Loan" value={sum} onChange={setSum} />
        <TextField label="Rate a year (%)" inputMode="decimal" help="Type the rate your bank offers. We start with an example." value={typed} onChange={(event) => setTyped(event.target.value.replace(/[^\d.,]/g, '').slice(0, 5))} />
        <label className="block font-medium">Years: {years}<input type="range" min={5} max={40} value={years} onChange={(event) => setYears(Number(event.target.value))} className="mt-2 h-11 w-full accent-action" /></label>
        <SelectField label="You pay" value={often} onChange={(event) => setOften(event.target.value as keyof typeof every)} options={Object.entries(every).map(([value, [label]]) => ({ value, label: label[0]?.toUpperCase() + label.slice(1) }))} />
        <Money label="Something extra each month" value={extra} onChange={setExtra} />
    </>} right={<>
        <Sum label={`You pay ${words}`} value={dollars((usually.monthly + extra) * share)} note={extra > 0 && saved > 0 ? `You finish ${time(saved)} sooner and save ${dollars(usually.interest - now.interest)} of interest.` : `For ${years} years, loan and interest together.`} />
        <Lines rows={[['Loan', dollars(sum)], ['Interest over the whole time', dollars(now.interest)], ['You pay in all', dollars(sum + now.interest), true], ['If the rate goes up by 3%', `${dollars((high.monthly + extra) * share)} ${words}`]]} />
        <div className="rounded-2xl border border-line p-4 sm:p-5"><h2 className="mb-2 text-lg font-bold">What you still owe</h2><LineChart title="What you still owe" labels={Array.from({ length: last }, (_, at) => (at === 0 ? 'Start' : `Year ${at}`))} series={[...(extra > 0 ? [{ name: 'With extra', values: Array.from({ length: last }, (_, at) => Math.round(now.owed[at] ?? 0)) }] : []), { name: extra > 0 ? 'Without extra' : 'You owe', values: usually.owed.map(Math.round) }]} unit="$" /></div>
    </>} />;
}

function Sell({ price, setPrice, first }: { price: number; setPrice: (price: number) => void; first: Fee[] }) {
    const [part, setPart] = useState('2.0');
    const fees = useAnswer<Fee[]>(`/calculators/fees?price=${Math.max(1, price)}`) ?? first;
    const agent = Math.round((price * Math.min(10, Number(part.replace(',', '.')) || 0)) / 100);
    const most = Math.max(1, ...fees.map((one) => one.full));
    return <Two left={<>
        <Money label="Price you hope for" value={price} onChange={setPrice} />
        <TextField label="Fee of your agent (%)" inputMode="decimal" help="Ask your agent. Every agent is different." value={part} onChange={(event) => setPart(event.target.value.replace(/[^\d.,]/g, '').slice(0, 4))} />
    </>} right={fees.length === 0 ? <p className="rounded-2xl border border-line p-8 text-center text-lg text-ink-soft">Our prices come soon.</p> : <>
        <Sum label="Listing your home on SRE" value={`from ${formatMoney(Math.min(...fees.map((one) => one.full)))}`} note="With GST. One price for everyone." />
        <ul className="grid gap-3 sm:grid-cols-2">{fees.map((one) => <li key={one.name} className="rounded-2xl border border-line p-5">
            <h2 className="text-lg font-bold">{one.name}</h2><p className="mt-1 text-3xl font-bold">{formatMoney(one.full)}</p><p className="text-ink-soft">{one.full > one.now ? `${formatMoney(one.now)} first, the rest later` : 'Paid once'}</p>
            <span aria-hidden className="mt-3 block h-2.5 overflow-hidden rounded-pill bg-line"><span className="flex h-full" style={{ width: `${(one.full / most) * 100}%` }}><span className="h-full bg-chart-1" style={{ width: `${one.shared ? 100 - (one.shared / one.full) * 100 : 100}%` }} /><span className="h-full flex-1 bg-chart-3" /></span></span>
            <p className="mt-3">{one.shared === null ? 'A part goes to people who share your home, once that part is set.' : <><strong className="text-good">{formatMoney(one.shared)}</strong> of it is the bonus for people who share your home.</>}</p>
        </li>)}</ul>
        <Lines rows={[['Fee of your agent', dollars(agent)], ['Left after the agent and our lowest price', dollars(price - agent - Math.min(...fees.map((one) => one.full)) / 100), true]]} />
        <p className="text-ink-soft">Before your loan, conveyancer and tax. <Link href={`/prices?price=${price}`} className="inline-flex min-h-11 items-center font-medium text-action-dark underline">See what each package does</Link></p>
    </>} />;
}
