import { Head, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { formatDate, formatMoney, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { CopyButton } from '@/ui/copy-button';
import { SelectField, TextField } from '@/ui/field';
import { Check, Printer } from '@/ui/icons';

type Fee = { key: string; name: string; summary: string | null; points: string[]; words: string; now: number | null; full: number | null };
type Props = { kinds: { value: string; label: string }[]; asked: { kind: string; for: 'sale' | 'rent'; value: number | null }; sides: { agent: Fee[]; seller?: Fee[] }; agent: string };

/** The price of each package for one property, before there is a listing. */
export default function Estimate({ kinds, asked, sides, agent }: Props) {
    const [address, setAddress] = useState('');
    const [typed, setTyped] = useState(asked.value === null ? '' : String(asked.value));
    const [side, setSide] = useState<'agent' | 'seller'>('agent');
    const [picked, setPicked] = useState<string | null>(null);
    const soon = useRef<ReturnType<typeof setTimeout>>(undefined);
    useEffect(() => () => clearTimeout(soon.current), []);
    const ask = (change: Partial<{ kind: string; for: string; value: string }>, wait = 0) => {
        clearTimeout(soon.current);
        soon.current = setTimeout(() => router.get('/publish/cost', { kind: asked.kind, for: asked.for, value: typed, ...change }, { preserveState: true, preserveScroll: true, replace: true, only: ['asked', 'sides'] }), wait);
    };
    const isRent = asked.for === 'rent';
    const fees = (side === 'seller' ? sides.seller : undefined) ?? sides.agent;
    const chosen = fees.find((one) => one.key === picked) ?? null;
    const word = kinds.find((one) => one.value === asked.kind)?.label ?? '';
    const value = asked.value === null ? '' : `${formatMoney(asked.value * 100)}${isRent ? ' a week' : ''}`;
    const line = (one: Fee) => `${one.name}: ${one.full === null ? '' : formatMoney(one.full)}${one.now !== null && one.full !== null && one.now < one.full ? ` (${formatMoney(one.now)} at the start)` : ''}, GST included`;
    const today = formatDate(new Date().toISOString());
    const words = ['Estimated advertising cost on Social Real Estate', address.trim() || null, `${word}, ${isRent ? 'for rent' : 'for sale'}, ${value}`, '', ...(chosen ? [line(chosen), chosen.words] : fees.map(line)), '', `Prices of ${today}. The price is counted again from the final ${isRent ? 'rent' : 'price'} of the listing.`, 'Please answer with a yes, and I will prepare the listing.', agent].filter((one) => one !== null).join('\n');
    return (
        <>
            <Head title="Package cost" />
            <PageTitle title="Package cost" actions={<ButtonLink look="line" href="/listings/new">Add a listing</ButtonLink>}>See what each package costs before you list. Show it to the owner and get a yes.</PageTitle>
            <div className="grid gap-4 lg:grid-cols-[1fr_1.7fr] lg:items-start lg:gap-5">
                <Card title="The property" className="print:hidden"><div className="grid gap-4">
                    <TextField label="Address (if you know it)" autoComplete="off" maxLength={160} placeholder="Such as 12 Sample Street, Geelong" help="Only for the words to the owner. We do not save it." value={address} onChange={(event) => setAddress(event.target.value)} />
                    <div className="grid grid-cols-2 gap-4"><SelectField label="Property type" options={kinds} value={asked.kind} onChange={(event) => ask({ kind: event.target.value })} /><SelectField label="For" options={[{ value: 'sale', label: 'Sale' }, { value: 'rent', label: 'Rent' }]} value={asked.for} onChange={(event) => { setTyped(''); setPicked(null); setSide('agent'); ask({ for: event.target.value, value: '' }); }} /></div>
                    <TextField label={isRent ? 'Weekly rent ($)' : 'Estimated value ($)'} required inputMode="numeric" placeholder={isRent ? 'Such as 550' : 'Such as 750,000'} value={typed === '' ? '' : formatNumber(Number(typed))} onChange={(event) => { const next = event.target.value.replace(/\D/g, '').slice(0, 10); setTyped(next); ask({ value: next }, 400); }} />
                    {sides.seller && <fieldset><legend className="mb-1.5 font-medium">Who pays?</legend><div className="grid grid-cols-2 gap-2">{([['agent', 'Agent Paid'], ['seller', 'Seller Paid']] as const).map(([key, label]) => <button key={key} type="button" aria-pressed={side === key} onClick={() => { setSide(key); setPicked(null); }} className={`min-h-12 rounded-control border px-3 font-medium ${side === key ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`}>{label}</button>)}</div></fieldset>}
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
                        <div className="print:hidden"><Card title="Send it to the owner"><p className="text-ink-soft">{chosen ? `Only ${chosen.name} is in the words.` : 'All packages are in the words. Press one above to send only that.'}</p><p className="mt-3 rounded-control bg-canvas p-4 whitespace-pre-line">{words}</p><div className="mt-4 grid gap-2.5 sm:grid-cols-3"><CopyButton text={words} name="the words" className="w-full" /><ButtonLink plain look="line" href={`mailto:?subject=${encodeURIComponent(`Estimated advertising cost${address.trim() ? `, ${address.trim()}` : ''}`)}&body=${encodeURIComponent(words)}`}>Open in email</ButtonLink><Button look="line" onClick={() => window.print()}><Printer size={18} aria-hidden />Print or PDF</Button></div></Card></div>
                    </>}
                </div>
            </div>
        </>
    );
}
