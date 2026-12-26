import { useEffect, useState, type ReactNode } from 'react';
import { formatDay, formatMoney } from '@/lib/format';
import { every, loan } from '@/lib/loan';
import { ButtonLink } from '@/ui/button';
import { LineChart } from '@/ui/charts';
import { HeartHandshake, House, HouseHeart, KeyRound, Landmark } from '@/ui/icons';
import { SiteShell, wide } from '@/ui/public/site-shell';
import { Answer, BigSum, Box, dollars, Slide, Tiles } from './sum-parts';

type Tab = 'buy' | 'loan' | 'sell';
type Duty = { sum: number; isMost: boolean; notes: string[]; source: string; checked: string; states: { state: string; sum: number; isMost: boolean }[] };
type Fee = { name: string; now: number; full: number; shared: number | null };
type Props = { tab: Tab; price: number; state: string; states: Record<string, string>; rate: number; fees: Fee[] };
const tabs = [['buy', 'Buying', 'Stamp duty and deposit', House, 'bg-[#29a77f]'], ['loan', 'Loan', 'What you pay back', Landmark, 'bg-[#f0a020]'], ['sell', 'Selling', 'Our price and the bonus', HeartHandshake, 'bg-[#0d6efd]']] as const;
const green = '#2fc293';
const amber = '#f7b13c';
const blue = '#4d9bff';
const picks: [number, string][] = [[500000, '$500k'], [750000, '$750k'], [1000000, '$1M'], [1500000, '$1.5M']];

/** Asks the server once someone stops moving. */
function useAnswer<Got>(address: string): Got | null {
    const [answer, setAnswer] = useState<Got | null>(null);
    useEffect(() => {
        const stop = new AbortController();
        const timer = setTimeout(() => { fetch(address, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (got) => { if (got.ok) setAnswer((await got.json()) as Got); }).catch(() => undefined); }, 180);
        return () => { clearTimeout(timer); stop.abort(); };
    }, [address]);
    return answer;
}

export default function Calculators(props: Props) {
    const [tab, setTab] = useState<Tab>(props.tab);
    const [price, setPrice] = useState(props.price);
    const [state, setState] = useState(props.state);
    const [sum, setSum] = useState(Math.round(props.price * 0.8));
    // The address keeps the numbers, so a link sent to a partner opens the same sum.
    useEffect(() => { const timer = setTimeout(() => window.history.replaceState(window.history.state, '', `/calculators?show=${tab}&price=${price}&state=${state}`), 400); return () => clearTimeout(timer); }, [tab, price, state]);
    return (
        <SiteShell title="Calculators">
            <div className="bg-[#252b30] bg-[url(/brand/hero.webp)] bg-cover bg-center px-4 py-9 max-md:bg-left md:py-14">
                <h1 className="text-center text-3xl font-bold text-white text-shadow-lg sm:text-5xl">What will it cost?</h1>
                <div className="mx-auto mt-6 w-full max-w-3xl rounded-2xl bg-white/97 p-4 shadow-xl sm:p-7">
                    <div role="tablist" aria-label="Calculators" className="grid grid-cols-3 gap-2 sm:gap-4">{tabs.map(([key, label, words, Icon, colour]) => <button key={key} type="button" role="tab" id={`tab-${key}`} aria-controls="sums" aria-selected={tab === key} onClick={() => setTab(key)} className={`flex flex-col items-center gap-2 rounded-xl border-2 px-1 py-3 transition-colors ${tab === key ? 'border-action bg-action-soft' : 'border-transparent hover:bg-canvas'}`}><span aria-hidden className={`grid size-13 place-items-center rounded-pill text-white ${colour}`}><Icon size={26} /></span><span className="leading-tight"><strong className="block text-lg">{label}</strong><span className="text-sm text-ink-soft max-sm:hidden">{words}</span></span></button>)}</div>
                    <div className="mt-5 border-t border-line pt-5">{tab === 'loan' ? <BigSum label="You borrow" value={sum} onChange={setSum} step={10000} /> : <BigSum label={tab === 'buy' ? 'Price of the home' : 'Price you hope for'} value={price} onChange={(next) => { setPrice(next); setSum(Math.round(next * 0.8)); }} step={10000} />}</div>
                    <div className="mx-auto mt-2 max-w-xl"><Quick value={tab === 'loan' ? sum : price} onChange={tab === 'loan' ? setSum : (next) => { setPrice(next); setSum(Math.round(next * 0.8)); }} /></div>
                </div>
            </div>
            <div className="bg-canvas"><div id="sums" role="tabpanel" aria-labelledby={`tab-${tab}`} className={`${wide} py-7 md:py-10`}>
                {tab === 'buy' && <Buy price={price} state={state} setState={setState} states={props.states} toLoan={(next) => { setSum(next); setTab('loan'); window.scrollTo({ top: 0, behavior: 'smooth' }); }} />}
                {tab === 'loan' && <Repay sum={sum} rate={props.rate} />}
                {tab === 'sell' && <Sell price={price} first={props.fees} />}
                <p className="mx-auto mt-8 max-w-3xl text-center text-ink-soft">General information, not advice about money, tax or law. Ask your bank, a mortgage broker or a conveyancer before you decide.</p>
            </div></div>
        </SiteShell>
    );
}

function Quick({ value, onChange }: { value: number; onChange: (value: number) => void }) {
    return <Slide bare label="Sum" value={value} onChange={onChange} min={100000} max={3000000} step={10000} picks={picks} />;
}

/** On a phone the answer stays in sight while someone slides. */
const Two = ({ left, right, mini }: { left: ReactNode; right: ReactNode; mini: [string, number] }) => <><p aria-hidden className="sticky top-0 z-20 -mx-4 mb-4 flex items-baseline justify-between bg-[#252b30] px-5 py-3 text-white shadow-md lg:hidden"><span>{mini[0]}</span><strong className="text-2xl tabular-nums">{dollars(mini[1])}</strong></p><div className="grid gap-5 lg:grid-cols-[23rem_1fr] lg:items-start lg:gap-7"><div className="space-y-6 rounded-2xl border border-line bg-surface p-5 shadow-sm sm:p-6">{left}</div><div className="min-w-0 space-y-5">{right}</div></div></>;
const Chips = <Key extends string>({ label, items, value, onPick, columns }: { label: string; items: [Key, string][]; value: Key; onPick: (key: Key) => void; columns: string }) => <div><p className="font-medium">{label}</p><div role="group" aria-label={label} className={`mt-2 grid gap-2 ${columns}`}>{items.map(([key, words]) => <button key={key} type="button" aria-pressed={key === value} onClick={() => onPick(key)} className={`min-h-11 rounded-control border px-1 font-semibold ${key === value ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`}>{words}</button>)}</div></div>;

function Buy({ price, state, setState, states, toLoan }: { price: number; state: string; setState: (state: string) => void; states: Record<string, string>; toLoan: (sum: number) => void }) {
    const [who, setWho] = useState<'live' | 'first' | 'let'>('live');
    const [isNew, setNew] = useState(false);
    const [part, setPart] = useState(20);
    const [other, setOther] = useState(3000);
    const duty = useAnswer<Duty>(`/calculators/duty?state=${state}&price=${Math.max(1, price)}&who=${who}&new=${isNew ? 1 : 0}`);
    const deposit = Math.round((price * part) / 100);
    const most = Math.max(1, ...(duty?.states.map((one) => one.sum) ?? []));
    const row = duty === null ? [] : [...duty.states].sort((a, b) => a.sum - b.sum);
    return <Two mini={['You need about', deposit + (duty?.sum ?? 0) + other]} left={<>
        <Tiles label="You buy it" value={who} onPick={setWho} items={[['live', 'To live in', House], ['first', 'My first home', HouseHeart], ['let', 'To rent out', KeyRound]]} />
        <Chips label="State" columns="grid-cols-4" value={state} onPick={setState} items={Object.keys(states).map((one) => [one, one])} />
        {who === 'first' && ['QLD', 'SA'].includes(state) && <label className="flex min-h-11 items-center gap-3 font-medium"><input type="checkbox" checked={isNew} onChange={(event) => setNew(event.target.checked)} className="size-5 accent-action" />It is a new home</label>}
        <Slide label="Your deposit" value={part} onChange={setPart} min={5} max={60} step={1} show={(value) => `${value}%`} picks={[[5, '5%'], [10, '10%'], [20, '20%'], [30, '30%']]} help={part < 20 ? 'Under 20% most banks add lenders mortgage insurance. It is not in this sum.' : undefined} />
        <Slide label="Other costs" value={other} onChange={setOther} min={0} max={15000} step={250} help="Such as a conveyancer and a building check." />
    </>} right={duty === null ? <p className="py-16 text-center text-ink-soft">Working it out.</p> : <>
        <Answer label="You need about" before={duty.isMost ? 'at most' : ''} value={deposit + duty.sum + other} middle="In all" pieces={[{ label: 'Deposit', value: deposit, colour: green }, { label: `Stamp duty, ${state}`, value: duty.sum, colour: amber, note: duty.isMost ? 'under ' : undefined }, { label: 'Other costs', value: other, colour: blue }]}><p className="mt-2.5 text-white/85">and you borrow <strong className="text-white">{dollars(price - deposit)}</strong></p></Answer>
        <div className="grid gap-3 sm:grid-cols-2"><button type="button" onClick={() => toLoan(price - deposit)} className="min-h-13 rounded-control bg-action px-4 font-semibold text-white hover:bg-action-dark">See what the loan costs</button><ButtonLink look="line" href={`/search?market=buy&price_to=${price}`} className="min-h-13 bg-surface">Homes up to {dollars(price)}</ButtonLink></div>
        <Box title="Stamp duty in each state" note={`For the same ${dollars(price)}. Press a state to choose it.`}><ul className="grid gap-1.5">{row.map((one) => { const on = one.state === state; return <li key={one.state}><button type="button" aria-pressed={on} aria-label={`${states[one.state]}, ${dollars(one.sum)}`} onClick={() => setState(one.state)} className={`grid min-h-11 w-full grid-cols-[2.6rem_1fr_auto] items-center gap-3 rounded-control px-2.5 text-left hover:bg-canvas ${on ? 'bg-action-soft font-bold' : ''}`}><span>{one.state}</span><span aria-hidden className="h-3.5 overflow-hidden rounded-pill bg-line"><span className={`block h-full rounded-pill transition-[width] duration-500 motion-reduce:transition-none ${on ? 'bg-action' : 'bg-[#9dbdf0]'}`} style={{ width: `${(one.sum / most) * 100}%` }} /></span><span className="w-24 text-right tabular-nums">{one.isMost ? 'under ' : ''}{dollars(one.sum)}</span></button></li>; })}</ul></Box>
        <p className="text-ink-soft">{duty.notes.join(' ')} From the table of {states[state]}, which we read on {formatDay(duty.checked)}. A buyer from another country pays more. <a href={duty.source} target="_blank" rel="noopener" className="inline-flex min-h-11 items-center font-medium text-action-dark underline">See the official page</a></p>
    </>} />;
}

function Repay({ sum, rate: usual }: { sum: number; rate: number }) {
    const [rate, setRate] = useState(usual);
    const [years, setYears] = useState(30);
    const [extra, setExtra] = useState(0);
    const [often, setOften] = useState<keyof typeof every>('month');
    const [words, share] = every[often];
    const usually = loan(sum, rate, years);
    const now = extra > 0 ? loan(sum, rate, years, extra) : usually;
    const months = usually.months - now.months;
    const time = [Math.floor(months / 12) > 0 ? `${Math.floor(months / 12)} ${Math.floor(months / 12) === 1 ? 'year' : 'years'}` : '', months % 12 > 0 ? `${months % 12} ${months % 12 === 1 ? 'month' : 'months'}` : ''].filter(Boolean).join(' and ');
    const last = Math.max(usually.owed.length, now.owed.length);
    const others = [0, 1, 2, 3].map((more) => ({ rate: rate + more, pay: (loan(sum, rate + more, years).monthly + extra) * share }));
    const high = Math.max(1, others.at(-1)?.pay ?? 1);
    return <Two mini={[`You pay ${words}`, (usually.monthly + extra) * share]} left={<>
        <Slide label="Rate a year" value={rate} onChange={setRate} min={1} max={12} step={0.05} show={(value) => `${value.toFixed(2)}%`} help="Use the rate that your bank offers. We start with an example." />
        <Slide label="Time" value={years} onChange={setYears} min={5} max={40} step={1} show={(value) => `${value} years`} picks={[[15, '15'], [20, '20'], [25, '25'], [30, '30']]} />
        <Chips label="You pay" columns="grid-cols-3" value={often} onPick={setOften} items={[['month', 'Month'], ['fortnight', '2 weeks'], ['week', 'Week']]} />
        <Slide label="Extra each month" value={extra} onChange={setExtra} min={0} max={3000} step={50} picks={[[0, 'None'], [200, '$200'], [500, '$500'], [1000, '$1,000']]} />
    </>} right={<>
        <Answer label={`You pay ${words}`} value={(usually.monthly + extra) * share} middle="In all" pieces={[{ label: 'Loan', value: sum, colour: green }, { label: 'Interest', value: now.interest, colour: amber }]}>{extra > 0 && months > 0 ? <p className="mt-2.5 text-white/90">You finish <strong className="text-white">{time} sooner</strong> and save <strong className="text-white">{dollars(usually.interest - now.interest)}</strong>.</p> : <p className="mt-2.5 text-white/85">Try something extra, and see how much sooner you finish.</p>}</Answer>
        <Box title="If the rate goes up" note={`What you then pay ${words}.`}><ul className="grid gap-3">{others.map((one, at) => <li key={at} className="grid grid-cols-[4.2rem_1fr_auto] items-center gap-3"><span className={at === 0 ? 'font-bold' : ''}>{one.rate.toFixed(2)}%</span><span aria-hidden className="h-3.5 overflow-hidden rounded-pill bg-line"><span className={`block h-full rounded-pill transition-[width] duration-500 motion-reduce:transition-none ${['bg-chart-3', 'bg-[#f0c14d]', 'bg-chart-2', 'bg-bad'][at]}`} style={{ width: `${(one.pay / high) * 100}%` }} /></span><span className="w-32 text-right font-semibold tabular-nums">{dollars(one.pay)}{at > 0 && <span className="block text-sm font-normal text-ink-soft">+{dollars(one.pay - (others[0]?.pay ?? 0))}</span>}</span></li>)}</ul></Box>
        <Box title="What you still owe"><LineChart title="What you still owe" labels={Array.from({ length: last }, (_, at) => (at === 0 ? 'Start' : `Year ${at}`))} series={[...(extra > 0 ? [{ name: 'With extra', values: Array.from({ length: last }, (_, at) => Math.round(now.owed[at] ?? 0)) }] : []), { name: extra > 0 ? 'Without extra' : 'You owe', values: usually.owed.map(Math.round) }]} unit="$" /></Box>
    </>} />;
}

/** What selling costs, and what is left. */
function Sell({ price, first }: { price: number; first: Fee[] }) {
    const [part, setPart] = useState(2);
    const [other, setOther] = useState(2000);
    const [chosen, setChosen] = useState<string | null>(null);
    const fees = useAnswer<Fee[]>(`/calculators/fees?price=${Math.max(1, price)}`) ?? first;
    const agent = (price * part) / 100;
    const fee = fees.find((one) => one.name === chosen) ?? fees[0];
    if (!fee) return <p className="rounded-2xl border border-line bg-surface p-10 text-center text-lg text-ink-soft">Our prices come soon.</p>;
    const ours = fee.full / 100;
    return <Two mini={['You keep about', Math.max(0, price - agent - ours - other)]} left={<>
        <Slide label="Fee of your agent" value={part} onChange={setPart} min={0} max={4} step={0.05} show={(value) => `${value.toFixed(2)}%`} help="Ask your agent. Every agent is different." />
        <Slide label="Other costs" value={other} onChange={setOther} min={0} max={20000} step={250} help="Such as a conveyancer, photos and styling." />
    </>} right={<>
        <Answer label="You keep about" value={Math.max(0, price - agent - ours - other)} middle="Costs" pieces={[{ label: 'Your agent', value: agent, colour: green }, { label: 'Listing on SRE', value: ours, colour: amber }, { label: 'Other costs', value: other, colour: blue }]}><p className="mt-2.5 text-white/85">before your loan and tax</p></Answer>
        <Box title="Choose how you list" note="With GST. One price for everyone."><ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">{fees.map((one) => { const on = one.name === fee.name; const to = one.shared === null ? 0 : (one.shared / one.full) * 100; return <li key={one.name}><button type="button" aria-pressed={on} onClick={() => setChosen(one.name)} className={`h-full w-full rounded-xl border-2 p-4 text-left transition-colors ${on ? 'border-action bg-action-soft' : 'border-line hover:border-line-strong'}`}>
            <span className="block text-lg font-bold">{one.name}</span><span className="mt-1 block text-3xl font-bold tabular-nums">{formatMoney(one.full)}</span><span className="text-ink-soft">{one.full > one.now ? `${formatMoney(one.now)} first, the rest later` : 'Paid once'}</span>
            <span aria-hidden className="mt-3 flex h-3 overflow-hidden rounded-pill bg-action"><span className="ml-auto h-full bg-chart-3" style={{ width: `${to}%` }} /></span>
            <span className="mt-2.5 block">{one.shared === null ? 'A part goes to people who share your home, once that part is set.' : <><strong className="text-good">{formatMoney(one.shared)}</strong> of it is the bonus for people who share your home.</>}</span>
        </button></li>; })}</ul></Box>
        <div className="grid gap-3 sm:grid-cols-2"><ButtonLink href="/agents" className="min-h-13">Compare Agents</ButtonLink><ButtonLink look="line" href={`/prices?price=${price}`} className="min-h-13 bg-surface">What each package does</ButtonLink></div>
    </>} />;
}
