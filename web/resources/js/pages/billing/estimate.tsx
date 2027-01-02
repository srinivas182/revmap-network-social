import { Head, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { formatDate, formatMoney, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { CopyButton } from '@/ui/copy-button';
import { SelectField, TextField } from '@/ui/field';
import { Check, Printer } from '@/ui/icons';
import { WhoPays } from '@/ui/who-pays';

type Fee = { key: string; name: string; summary: string | null; points: string[]; words: string; now: number | null; full: number | null };
type Props = { kinds: { value: string; label: string }[]; asked: { kind: string; for: 'sale' | 'rent'; value: number | null }; sides: { agent: Fee[]; seller?: Fee[] }; agent: string; boost: { share: number; least: number; percent: number } | null; /** How long a package of a seller stays good. */ months: number };

/** The price of each package for one property, before there is a listing. */
export default function Estimate({ kinds, asked, sides, agent, boost, months }: Props) {
    const [address, setAddress] = useState('');
    const [typed, setTyped] = useState(asked.value === null ? '' : String(asked.value));
    const [side, setSide] = useState<'agent' | 'seller'>('agent');
    const [raise, setRaise] = useState('');
    const [picked, setPicked] = useState<string | null>(null);
    const soon = useRef<ReturnType<typeof setTimeout>>(undefined);
    useEffect(() => () => clearTimeout(soon.current), []);
    const ask = (change: Partial<{ kind: string; for: string; value: string }>, wait = 0) => {
        clearTimeout(soon.current);
        soon.current = setTimeout(() => router.get('/publish/cost', { kind: asked.kind, for: asked.for, value: typed, ...change }, { preserveState: true, preserveScroll: true, replace: true, only: ['asked', 'sides', 'boost'] }), wait);
    };
    const isRent = asked.for === 'rent';
    const fees = (side === 'seller' ? sides.seller : undefined) ?? sides.agent;
    const chosen = fees.find((one) => one.key === picked) ?? null;
    const word = kinds.find((one) => one.value === asked.kind)?.label ?? '';
    const value = asked.value === null ? '' : `${formatMoney(asked.value * 100)}${isRent ? ' a week' : ''}`;
    // Whole dollars, always rounded up, the same count as on the Boost page.
    const cost = (dollars: number) => (boost ? Math.ceil((dollars * 100_000_000) / boost.share) * 100 : 0);
    const up = boost && Number(raise) >= boost.least ? Number(raise) : 0;
    const total = chosen?.full != null && up > 0 ? chosen.full + cost(up) : null;
    const line = (one: Fee) => `${one.name}: ${one.full === null ? '' : formatMoney(one.full)}${one.now !== null && one.full !== null && one.now < one.full ? ` (${formatMoney(one.now)} at the start)` : ''}, GST included`;
    const today = formatDate(new Date().toISOString());
    const words = ['Estimated advertising cost on Social Real Estate', address.trim() || null, `${word}, ${isRent ? 'for rent' : 'for sale'}, ${value}`, '', ...(sides.seller ? [side === 'seller' ? `Seller Paid: the package stays good for ${months} months from the day the home is listed, also with another agent.` : 'Agent Paid: the package ends when the home is taken off the market.', ''] : []), ...(chosen ? [line(chosen), chosen.words] : fees.map(line)), ...(up > 0 ? [`Boost, the bonus for sharing goes up by $${formatNumber(up)}: ${formatMoney(cost(up))}, GST included`, ...(total === null ? [] : [`Together: ${formatMoney(total)}`])] : []), '', `Prices of ${today}. The price is counted again from the final ${isRent ? 'rent' : 'price'} of the listing.`, 'Please answer with a yes, and I will prepare the listing.', agent].filter((one) => one !== null).join('\n');
    return (
        <>
            <Head title="Package cost" />
            <PageTitle title="Package cost" actions={<ButtonLink look="line" href="/listings/new">Add a listing</ButtonLink>}>See what each package costs before you list. Show it to the owner and get a yes.</PageTitle>
            <div className="grid gap-4 lg:grid-cols-[1fr_1.7fr] lg:items-start lg:gap-5">
                <Card title="The property" className="print:hidden"><div className="grid gap-4">
                    <TextField label="Address (if you know it)" autoComplete="off" maxLength={160} placeholder="Such as 12 Sample Street, Geelong" help="Only for the words to the owner. We do not save it." value={address} onChange={(event) => setAddress(event.target.value)} />
                    <div className="grid grid-cols-2 gap-4"><SelectField label="Property type" options={kinds} value={asked.kind} onChange={(event) => ask({ kind: event.target.value })} /><SelectField label="For" options={[{ value: 'sale', label: 'Sale' }, { value: 'rent', label: 'Rent' }]} value={asked.for} onChange={(event) => { setTyped(''); setPicked(null); setSide('agent'); ask({ for: event.target.value, value: '' }); }} /></div>
                    <TextField label={isRent ? 'Weekly rent ($)' : 'Estimated value ($)'} required inputMode="numeric" placeholder={isRent ? 'Such as 550' : 'Such as 750,000'} value={typed === '' ? '' : formatNumber(Number(typed))} onChange={(event) => { const next = event.target.value.replace(/\D/g, '').slice(0, 10); setTyped(next); ask({ value: next }, 400); }} />
                    {sides.seller && <WhoPays value={side} onChange={(next) => { setSide(next); setPicked(null); }} agent={`The package ends when the home is taken off the market. There are no ${months} months to use it again.`} seller={`The package stays good for ${months} months from the day the home is listed, also with another agent. If the price goes up later and the package costs more, the seller pays the difference, because packages go by the price.`} />}
                </div></Card>
                <div className="grid gap-4 lg:gap-5">
                    {address.trim() !== '' && <p className="hidden text-lg font-semibold print:block">{address}</p>}
                    {fees.length === 0 ? <Notice>No package is on sale for this kind of property yet.</Notice> : asked.value === null ? <Notice>Type {isRent ? 'the weekly rent' : 'the estimated value'}, and the price of each package stands here.</Notice> : <>
                        <div className="grid gap-3 sm:grid-cols-2">{fees.map((one) => { const on = one.key === picked; return (
                            <button key={one.key} type="button" aria-pressed={on} onClick={() => setPicked(on ? null : one.key)} className={`flex flex-col rounded-card border-2 bg-surface p-4 text-left sm:p-5 ${on ? 'border-action bg-action-soft' : 'border-line hover:border-line-strong'}`}>
                                <span className="flex items-start justify-between gap-3"><strong className="text-lg">{one.name}</strong><span aria-hidden className={`grid size-7 shrink-0 place-items-center rounded-pill border-2 ${on ? 'border-action bg-action text-white' : 'border-line-strong'}`}>{on && <Check size={17} />}</span></span>
                                <strong className="mt-1 text-2xl">{one.full === null ? 'Not set yet' : formatMoney(one.full)}</strong>
                                <span className="text-ink-soft">{one.now !== null && one.full !== null && one.now < one.full ? `${formatMoney(one.now)} at the start, the rest later` : 'Paid at the start'}</span>
                                <span className="mt-3 text-sm">{one.words}</span>
                            </button>
                        ); })}</div>
                        <p className="text-sm text-ink-soft">GST is included. This is an estimate for {value}, from the prices of {today}. The price is counted again from the final {isRent ? 'rent' : 'price'} of the listing.</p>
                        {boost && chosen?.key !== 'basic' && <Card title="Boost, if you want it"><p>A boost raises the bonus for people who share the home. When you pay {boost.percent}% of the package on top, or more, the home is Featured: it stands on top of the search, with a large card and more photos. Below that it is Boosted: it stands under the Featured homes and above all homes without a raise, with a normal card. Both stay until the home is sold or withdrawn.</p>
                            <div className="mt-4 grid gap-4 sm:grid-cols-2 sm:items-end"><TextField label="Raise the bonus by ($)" inputMode="numeric" placeholder={`From ${boost.least}`} error={raise !== '' && up === 0 ? `The smallest raise is $${boost.least}.` : undefined} value={raise} onChange={(event) => setRaise(event.target.value.replace(/\D/g, '').slice(0, 5))} />
                                <div className="flex flex-wrap gap-2 print:hidden">{[boost.least, boost.least * 2, boost.least * 4].map((sum) => <button key={sum} type="button" aria-pressed={up === sum} onClick={() => setRaise(up === sum ? '' : String(sum))} className={`min-h-12 flex-1 rounded-control border px-3 ${up === sum ? 'border-action bg-action-soft' : 'border-line-strong hover:bg-canvas'}`}><strong className="block">+${sum}</strong><span className="text-sm text-ink-soft">{formatMoney(cost(sum))}</span></button>)}</div></div>
                            {up > 0 && <dl className="mt-4 grid gap-1.5 border-t border-line pt-4">{chosen?.full != null && <div className="flex justify-between gap-4"><dt>{chosen.name}</dt><dd>{formatMoney(chosen.full)}</dd></div>}<div className="flex justify-between gap-4"><dt>Boost, +${formatNumber(up)}</dt><dd>{formatMoney(cost(up))}</dd></div>{total !== null && chosen?.full != null ? <><div className="flex justify-between gap-4 text-lg font-bold"><dt>Together</dt><dd>{formatMoney(total)}</dd></div><p className="rounded-control bg-canvas px-4 py-3">{cost(up) * 100 >= chosen.full * boost.percent ? <strong>The home is Featured.</strong> : <>The home is <strong>Boosted</strong>. It becomes Featured when the boost costs {formatMoney((chosen.full * boost.percent) / 100)} or more.</>}</p></> : <p className="text-sm text-ink-soft">Press a package above to see both together.</p>}</dl>}
                            <p className="mt-3 text-sm text-ink-soft">You add it after the listing is live, under Boost property ranking. GST is included.</p></Card>}
                        <div className="print:hidden"><Card title="Send it to the owner"><p className="text-ink-soft">{chosen ? `Only ${chosen.name} is in the words.` : 'All packages are in the words. Press one above to send only that.'}</p><p className="mt-3 rounded-control bg-canvas p-4 whitespace-pre-line">{words}</p><div className="mt-4 grid gap-2.5 sm:grid-cols-3"><CopyButton text={words} name="the words" className="w-full" /><ButtonLink plain look="line" href={`mailto:?subject=${encodeURIComponent(`Estimated advertising cost${address.trim() ? `, ${address.trim()}` : ''}`)}&body=${encodeURIComponent(words)}`}>Open in email</ButtonLink><Button look="line" onClick={() => window.print()}><Printer size={18} aria-hidden />Print or PDF</Button></div></Card></div>
                    </>}
                </div>
            </div>
        </>
    );
}
