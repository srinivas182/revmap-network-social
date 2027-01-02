import { Head, Link, router, usePage } from '@inertiajs/react';
import { Check, House, Lock } from '@/ui/icons';
import { useRef, useState } from 'react';
import { formatDate, formatMoney, formatNumber } from '@/lib/format';
import { useMayOpen } from '@/lib/may-open';
import { AtSettlement } from '@/ui/at-settlement';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { SelectField, TextField } from '@/ui/field';
import { WhoPays, type Payer } from '@/ui/who-pays';
import { StepsSlider } from '@/pages/boosts/steps-slider';

type Fee = { now: number; full: number; later: { now: number; full: number } } | null;
type Home = { id: number; address: string; rental: boolean; kindLabel: string; price: string; photo: string | null; missing: string[]; /** Where the first missing thing is filled in. */ step: string; fromCrm: boolean; value: number | null; needsValue: boolean; ready: boolean; forSeller: boolean; fees: Record<string, Fee | undefined>; paid: { name: string; until: string | null; rest: number; mine: boolean } | null; seller: { name: string | null; email: string; asked: boolean } | null };
type Campaign = { key: string; name: string; summary: string | null; points: string[]; words: string; rental: boolean; credits: number };
type Props = { extra: number; lender: { name: string } | null; asked: { campaign: string | null } | null; maySeller: boolean; usual: { agents: number; early: number; soon: number; all: number }; open: boolean; codes: boolean; mayPay: boolean; payer: string | null; mayChoose: boolean; runsTeam: boolean; chosen: number[]; saved: string | null; self: boolean; monthly: number | null; campaigns: Campaign[]; homes: Home[]; months: number; backDays: number; isOwner: boolean };

export default function Publish({ extra, open, codes, mayPay, payer, mayChoose, runsTeam, chosen, self, monthly, campaigns, homes, months, backDays, isOwner, usual, maySeller, lender, asked }: Props) {
    const mayOpen = useMayOpen();
    const errors = usePage().props.errors as Record<string, string>;
    const first = homes.find((one) => chosen.includes(one.id)) ?? homes[0];
    const sides = [false, true].filter((rental) => homes.some((one) => one.rental === rental) && campaigns.some((one) => one.rental === rental));
    const [rental, setRental] = useState(first?.rental && sides.includes(true) ? true : (sides[0] ?? false));
    /** The agent chose the package. The others open with one press. */
    const [others, setOthers] = useState(false);
    const fitting = campaigns.filter((one) => one.rental === rental);
    const wished = asked && !others ? fitting.filter((one) => one.key === asked.campaign) : [];
    const offers = wished.length > 0 ? wished : fitting;
    const [picked, setPicked] = useState<string | null>(asked?.campaign ?? null);
    const campaign = offers.find((one) => one.key === picked) ?? offers[0];
    const [ids, setIds] = useState<number[]>(chosen);
    const [values, setValues] = useState<Record<number, string>>({});
    const [code, setCode] = useState('');
    const [tease, setTease] = useState(false);
    const [plan, setPlan] = useState({ agents: usual.agents, members: usual.early });
    const [later, setLater] = useState(String(usual.soon));
    const phased = campaign?.key === 'phased_release';
    const [busy, setBusy] = useState(false);
    /** Who pays, when an agent may choose. The agency pays in its own login, or on its monthly bill. */
    const [who, setWho] = useState<'agency' | 'me'>('agency');
    /** Agent Paid or Seller Paid. A rental has no seller. */
    const [payerSide, setSide] = useState<Payer>('agent');
    const side = maySeller && !rental ? payerSide : 'agent';
    const [emails, setEmails] = useState<Record<number, string>>({});
    const asks = !mayPay || (mayChoose && who === 'agency' && monthly === null);
    const shown = homes.filter((one) => one.rental === rental);
    const fits = (one: Home) => one.ready && one.paid === null && (side === 'seller' ? one.forSeller : (campaign !== undefined && one.fees[campaign.key] !== undefined));
    const cart = shown.filter((one) => ids.includes(one.id) && fits(one));
    const fee = (one: Home) => (campaign ? one.fees[campaign.key] : null) ?? null;
    const now = cart.reduce((sum, one) => sum + (fee(one)?.now ?? 0), 0);
    const full = cart.reduce((sum, one) => sum + (fee(one)?.full ?? 0), 0);
    /** On the monthly bill, with what paying later costs more. */
    const laterFull = cart.reduce((sum, one) => sum + (fee(one)?.later.full ?? 0), 0);
    const unpriced = cart.filter((one) => fee(one) === null);
    const all = shown.filter(fits);
    const turn = (id: number) => setIds(ids.includes(id) ? ids.filter((one) => one !== id) : [...ids, id]);
    const price = (more: Record<number, string>) => router.reload({ only: ['homes'], data: { homes: ids.join(','), values: more } });
    const soon = useRef<ReturnType<typeof setTimeout>>(undefined);
    // The fee appears while they type, with no button to press.
    const type = (id: number, text: string) => { const more = { ...values, [id]: text.replace(/\D/g, '').slice(0, 10) }; setValues(more); clearTimeout(soon.current); soon.current = setTimeout(() => price(more), 500); };
    const toAgency = () => router.post('/publish/ask', { homes: cart.map((one) => one.id), campaign: campaign?.key ?? '' }, { preserveState: true, onStart: () => setBusy(true), onSuccess: () => setSent(cart.map((one) => one.address)), onFinish: () => setBusy(false) });
    const pay = (onBill = false, settlement = false) => router.post('/publish', { settlement, who: mayChoose ? who : null, monthly: onBill, homes: cart.map((one) => one.id), campaign: campaign?.key ?? '', values, code, ...(phased && { tease, agent_days: plan.agents, early_days: plan.members, soon_days: later }) }, { preserveScroll: true, onStart: () => setBusy(true), onError: () => setBusy(false) });
    const [sent, setSent] = useState<string[]>([]);
    if (homes.length === 0) return <><Head title="Choose a package" /><PageTitle title="Choose a package" /><Card><Empty title="No homes are waiting">New homes from your CRM, and drafts you write here, appear on this page.</Empty><div className="flex justify-center pb-4">{mayOpen('/listings') ? <ButtonLink href="/listings">My listings</ButtonLink> : mayOpen('/sell') ? <ButtonLink href="/sell">My home</ButtonLink> : <ButtonLink href="/dashboard">Dashboard</ButtonLink>}</div></Card></>;
    return (
        <>
            <Head title="Choose a package" />
            <PageTitle title={asked ? (homes.length === 1 ? `Pay for ${homes[0]?.address}` : `Pay for ${homes.length} homes`) : 'Choose a package'}>{asked ? 'Your agent asks you to pay for the package. Then the home is live.' : 'Pick the package, tick the homes, and see the whole cost before you pay.'}</PageTitle>
            {sent.length > 0 && <div className="mb-4"><Notice tone="good"><strong className="block text-lg">Your agency has it now</strong>{payer ?? 'Your agency'} reviews {sent.length === 1 ? sent[0] : `${sent.length} homes`} and pays for the package. Then the listing is active, and you get a message. Until then it stays a draft. <Link href="/listings" className="font-semibold underline">Back to My listings</Link></Notice></div>}
            {!open && <div className="mb-4"><Notice>Paying online opens soon. You can look at the packages now.</Notice></div>}
            {open && !mayPay && <div className="mb-4"><Notice>For Agent Paid, your principal pays. Choose the package and the homes, then press <strong>Ask my principal</strong>.</Notice></div>}
            {!asked && mayPay && !mayChoose && payer !== null && <div className="mb-4"><Notice>{payer} pays, and gets the invoice.{runsTeam && <> Your agents can publish too. <Link href="/team" className="font-semibold underline">Choose who may</Link></>}</Notice></div>}
            {self && <div className="mb-4"><Notice>You pay for your own homes. The invoice comes to you, not to your agency.</Notice></div>}
            {errors.order && <div className="mb-4"><Notice tone="bad">{errors.order}</Notice></div>}
            {homes.filter((one) => one.paid !== null).map((one) => <Paid key={one.id} home={one} />)}
            {sides.length > 1 && <div role="group" aria-label="Homes" className="mb-4 flex gap-2">{sides.map((one) => <button key={String(one)} type="button" aria-pressed={rental === one} onClick={() => setRental(one)} className={`min-h-11 rounded-pill border px-5 font-medium ${rental === one ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`}>{one ? 'For rent' : 'For sale'} {homes.filter((home) => home.rental === one).length}</button>)}</div>}
            {maySeller && !rental && <div className="mb-5"><WhoPays value={side} onChange={setSide} agent={`You or your agency pay SRE. The package ends when you take the home off the market. There are no ${months} months to use it again.`} seller={`The seller pays SRE. It is theirs for ${months} months from the day the home is listed. If the price goes up later and the package costs more, the seller pays the difference, because packages go by the price.`} /></div>}
            {side === 'seller' ? <div className="mb-5"><Notice>The seller chooses the package and sees the price. You only tick the homes and send.</Notice></div> : <><fieldset className="mb-5"><legend className="sr-only">Package</legend><div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                {offers.map((one) => { const on = one.key === campaign?.key; return (
                    <label key={one.key} className={`flex cursor-pointer flex-col rounded-card border-2 bg-surface p-4 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-action sm:p-5 ${on ? 'border-action' : 'border-line hover:border-line-strong'}`}>
                        <span className="flex items-center justify-between gap-3"><strong className="text-xl">{one.name}</strong><span aria-hidden className={`grid size-7 shrink-0 place-items-center rounded-pill border-2 ${on ? 'border-action bg-action text-white' : 'border-line-strong'}`}>{on && <Check size={17} />}</span></span>
                        <input type="radio" name="package" className="sr-only" checked={on} onChange={() => setPicked(one.key)} />
                        {one.summary && <span className="mt-0.5 text-ink-soft">{one.summary}</span>}
                        <span className="mt-3 grid gap-1.5">{one.points.map((point) => <span key={point} className="flex gap-2"><Check size={19} aria-hidden className="mt-0.5 shrink-0 text-good" />{point}</span>)}{one.credits > 0 && <span className="flex gap-2"><Check size={19} aria-hidden className="mt-0.5 shrink-0 text-good" />{one.credits} AI credits with each home</span>}</span>
                    </label>
                ); })}
            </div></fieldset>
            {asked && wished.length > 0 && fitting.length > 1 && <Button look="line" className="-mt-2 mb-5" onClick={() => setOthers(true)}>See the other packages</Button>}
            {phased && <div className="mb-5"><Card title={`Your ${usual.all} day campaign, in three steps`}><p className="mb-3 text-ink-soft">Move the two handles. After day {usual.all} the home stays on the site until it is sold or taken off.</p><StepsSlider all={usual.all} value={plan} onChange={setPlan} zone="Australia/Melbourne" />{usual.soon > 0 && <div className="mt-4 sm:w-1/2"><SelectField label="Coming soon, before it is live" help="Everyone sees it, and Socialisers share it" options={days([0, 2, 3, 5, 7, 10, 14], usual.soon)} value={later} onChange={(event) => setLater(event.target.value)} /></div>}<label aria-label="Show it as Coming soon" className="mt-4 flex min-h-11 cursor-pointer items-start gap-3"><input type="checkbox" checked={tease} onChange={(event) => setTease(event.target.checked)} className="mt-0.5 size-6 shrink-0 accent-action" /><span><strong className="block font-semibold">Show it as Coming soon</strong><span className="text-ink-soft">Everyone reads only the suburb, the bedrooms and the opening day</span></span></label><p className="mt-3 text-sm text-ink-soft">Once the home is on the site, a step can get shorter, not longer.</p></Card></div>}</>}
            <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <Card title="Homes" note={asked ? undefined : `${shown.length} waiting`}>
                    {all.length > 1 && <label className="flex min-h-12 cursor-pointer items-center gap-3 border-b border-line pb-2 font-medium"><input type="checkbox" className="size-5.5 accent-action" checked={cart.length === all.length} onChange={(event) => setIds(event.target.checked ? all.map((one) => one.id) : [])} />All {all.length} homes</label>}
                    <ul>{shown.map((one) => { const mine = fee(one); const may = fits(one); return (
                        <li key={one.id} className="border-t border-line first:border-0">
                            <label className={`flex items-start gap-3 py-3.5 ${may ? 'cursor-pointer' : ''}`}>
                                <input type="checkbox" aria-label={one.address} disabled={!may} className="mt-1 size-5.5 shrink-0 accent-action" checked={may && ids.includes(one.id)} onChange={() => turn(one.id)} />
                                {one.photo ? <img src={one.photo} alt="" width="96" height="72" loading="lazy" className="h-18 w-24 shrink-0 rounded-control object-cover" /> : <span className="grid h-18 w-24 shrink-0 place-items-center rounded-control bg-canvas text-ink-soft"><House size={24} aria-hidden /></span>}
                                <span className="min-w-0 flex-1 sm:flex sm:justify-between sm:gap-4">
                                    <span><strong className="block font-semibold">{one.address}</strong><span className="block text-ink-soft">{one.kindLabel}, {one.price}</span>{!one.ready && <span className="mt-1 block font-medium text-bad">Still needed:<span className="mt-0.5 block">{one.missing.map((some) => <span key={some} className="block">• {some}</span>)}</span></span>}{one.paid !== null && <span className="mt-1 block font-medium text-good">The seller has paid. Press “Put it on the site” at the top of this page</span>}{one.ready && one.paid === null && !may && campaign && <span className="mt-1 block text-ink-soft">{side === 'seller' ? 'SRE has no package for this kind of property now' : `${campaign.name} is not for this kind of property`}</span>}</span>
                                    {side === 'agent' && may && mine && <span className="mt-1 block shrink-0 sm:mt-0 sm:text-right"><strong className="text-lg">{formatMoney(mine.now)}</strong><span className="block text-sm text-ink-soft max-sm:ml-2 max-sm:inline">{mine.full > mine.now ? `of ${formatMoney(mine.full)}` : 'in all'}</span></span>}
                                </span>
                            </label>
                            {side === 'seller' && may && ids.includes(one.id) && <div className="mb-4 pl-8.5">{one.seller ? <p className="rounded-control bg-canvas px-4 py-3"><strong className="font-semibold">{one.seller.name ?? one.seller.email}</strong>{one.seller.asked ? ' was asked to pay already.' : one.seller.name ? ' gets a message.' : ' gets a new invitation.'}</p> : <TextField label="Email of the seller" type="email" inputMode="email" autoComplete="off" help="They join free, then choose and pay" value={emails[one.id] ?? ''} onChange={(event) => setEmails({ ...emails, [one.id]: event.target.value })} error={errors[`seller.${one.id}`]} />}</div>}
                            {side === 'agent' && may && one.needsValue && ids.includes(one.id) && <div className="mb-4 pl-8.5"><TextField label={rental ? 'Weekly rent ($)' : 'Expected price ($)'} help="Only for the fee. Nobody else sees it" inputMode="numeric" value={values[one.id] ? formatNumber(Number(values[one.id])) : ''} onChange={(event) => type(one.id, event.target.value)} /></div>}
                            {!one.ready && !one.fromCrm && <Link href={`/listings/${one.id}/edit?step=${one.step}&need=1`} className="mb-2 ml-8.5 inline-flex min-h-11 items-center rounded-control border border-bad px-4 font-semibold text-bad hover:bg-bad-soft">Finish it</Link>}
                        </li>
                    ); })}</ul>
                </Card>
                <div className="lg:sticky lg:top-4"><Card title={side === 'seller' ? 'Seller Paid' : 'What you pay'}>
                    {cart.length === 0 ? <p className="text-ink-soft">Tick at least one home.</p> : side === 'seller' ? <ul className="list-disc space-y-1.5 pl-5"><li>{cart.length === 1 ? 'The seller gets' : `${cart.length} sellers get`} a message, and one press to choose and pay.</li><li>The {months} months start on the day the home is listed.</li><li>Not sold yet? The seller lists it again on SRE at no new cost.</li><li>The seller may take the package to another agent.</li></ul> : (
                        <>
                            <dl className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-2"><dt className="text-ink-soft">{campaign?.name}</dt><dd className="text-right">{cart.length} {cart.length === 1 ? 'home' : 'homes'}</dd>{full > now && <><dt className="text-ink-soft">Later, at most</dt><dd className="text-right">{formatMoney(full - now)}</dd><dt className="text-ink-soft">Whole fee</dt><dd className="text-right">{formatMoney(full)}</dd></>}<dt className="border-t border-line pt-3 text-xl font-bold">Now</dt><dd className="border-t border-line pt-3 text-right text-xl font-bold">{formatMoney(now)}</dd></dl>
                            <p className="mt-1 text-sm text-ink-soft">GST is included.</p>
                            <p className="mt-3 rounded-control bg-canvas p-3.5">{campaign?.words}</p>
                            <p className="mt-2 text-sm text-ink-soft">{isOwner ? `Seller Paid. Good for ${months} months from today, the day your home is listed. If it does not sell, list it again on SRE as often as you like, also with another agent, at no new cost. It ends when the home is sold.` : `If you take the home off the market, ${backDays === 0 ? 'coming back needs a new package' : `you can bring it back until the end of ${backDays === 1 ? 'the next day' : `day ${backDays}`}. After that it needs a new package`}. Choose Seller Paid, and it is good for ${months} months.`}</p>
                            {codes && <div className="mt-3"><TextField label="Discount code" autoCapitalize="characters" autoComplete="off" value={code} onChange={(event) => setCode(event.target.value)} error={errors.code} help={code ? 'It comes off on the next page' : undefined} /></div>}
                        </>
                    )}
                    {side === 'agent' && unpriced.length > 0 && <div className="mt-3"><Badge tone="warn">Type a price for {unpriced.length} {unpriced.length === 1 ? 'home' : 'homes'}</Badge></div>}
                    {mayPay && mayChoose && side === 'agent' && <fieldset className="mt-4 border-t border-line pt-3.5"><legend className="float-left mb-2 w-full font-semibold">Agent Paid: which one?</legend><div className="clear-both grid gap-2">{([['agency', `${payer ?? 'My agency'} pays`, monthly === null ? 'They get it as a task, and pay in their own login. Then it is live.' : 'Choose below: on their monthly bill and live now, or send it to them to pay first.'], ['me', 'I pay', 'You pay on the next page. The invoice goes to you.']] as const).map(([key, word, text]) => <label key={key} aria-label={word} className="flex min-h-13 cursor-pointer items-start gap-3 rounded-control border border-line px-3.5 py-2.5 has-checked:border-action has-checked:bg-action-soft"><input type="radio" name="who" className="mt-1 size-4.5 accent-action" checked={who === key} onChange={() => setWho(key)} /><span><strong className="block font-semibold">{word}</strong><span className="text-sm text-ink-soft">{text}</span></span></label>)}</div></fieldset>}
                    {side === 'seller' ? <><Button className="mt-4 min-h-13 w-full" busy={busy} busyText="Asking" disabled={!open || cart.length === 0} onClick={() => router.post('/publish/seller', { homes: cart.map((one) => one.id), seller: emails }, { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{cart.length > 0 && cart.every((one) => one.seller?.asked) ? 'Ask the seller again' : 'Ask the seller to pay'}</Button><p className="mt-2.5 text-sm text-ink-soft">They choose the package, see the whole price and pay on Stripe’s secure page. Then the home is live. You pay nothing.</p></> : asks ? <><Button className="mt-4 min-h-13 w-full" busy={busy} busyText="Asking" disabled={cart.length === 0} onClick={toAgency}>Send it to my agency</Button><p className="mt-2.5 text-sm text-ink-soft">They get a task and a message with these homes, and pay in their own login. You hear when it is live.</p></> : (
                        <>
                            {monthly !== null && who !== 'me' && <><Button look={laterFull > full ? 'line' : 'action'} className="mt-4 w-full min-h-13" busy={busy} disabled={!open || cart.length === 0 || unpriced.length > 0 || laterFull > monthly} onClick={() => pay(true)}>Publish now, on the monthly bill{laterFull > full ? `: ${formatMoney(laterFull)}` : ''}</Button><p className="mt-1.5 text-sm text-ink-soft">{laterFull > full && <strong className="block text-ink">Pay now and save {formatMoney(laterFull - full)}. A 30 day account has an admin fee of {extra}%.</strong>}{laterFull > monthly ? `Over what is left of your limit: ${formatMoney(monthly)}.` : `Nothing to pay today. One bill on the first of next month. ${formatMoney(monthly)} left of your limit.`}</p></>}
                            {monthly !== null && mayChoose && who === 'agency' && <><Button look="line" className="mt-3 min-h-13 w-full" busy={busy} busyText="Asking" disabled={cart.length === 0} onClick={toAgency}>Send it to my agency, to pay now</Button><p className="mt-1.5 text-sm text-ink-soft">You see this button because your agency has a monthly bill, and you chose that it pays. They look at it first, and pay {full > 0 ? formatMoney(full) : ''} in their own login. You hear when it is live.</p></>}
                            {!(mayChoose && who === 'agency') && <Button look={monthly === null || laterFull > full ? 'action' : 'line'} className="mt-4 w-full min-h-13" busy={busy} busyText="Opening the payment page" disabled={!open || cart.length === 0 || unpriced.length > 0} onClick={() => pay()}><Lock size={18} aria-hidden />{now === 0 && cart.length > 0 ? 'Publish' : `Pay ${cart.length > 0 ? formatMoney(now) : ''} and publish`}</Button>}
                            {lender && now > 0 && !(mayChoose && who === 'agency') && <AtSettlement name={lender.name} total={full} busy={busy} disabled={!open || cart.length === 0 || unpriced.length > 0} onPress={() => pay(false, true)} />}
                            <p className="mt-2.5 text-sm text-ink-soft">You pay on Stripe’s secure page. We never see your card.{full > now ? ' The later part uses the same card or account.' : ''}</p>
                        </>
                    )}
                </Card></div>
            </div>
        </>
    );
}

const days = (some: number[], now: number) => [...new Set([...some, now])].sort((a, b) => a - b).map((one) => ({ value: String(one), label: one === 0 ? 'Skip this phase' : one === 1 ? '1 day' : `${one} days` }));

/** A package that the owner paid before. It costs nothing to use it again. */
function Paid({ home }: { home: Home }) {
    const [busy, setBusy] = useState(false);
    if (home.paid === null) return null;
    const waits = home.paid.rest > 0 && !home.paid.mine;
    return (
        <div className="mb-4"><Card title={`Paid already: ${home.address}`}>
            <p>Seller Paid: {home.paid.mine ? 'you' : 'the seller'} paid for {home.paid.name}. {home.paid.until === null ? `The months start on the day this home is listed.` : <>It is good until <strong className="font-semibold">{formatDate(home.paid.until)}</strong>, or until the home is sold.</>}</p>
            {home.paid.rest > 0 && <p className="mt-1 text-ink-soft">{home.paid.mine ? `The rest of that package, up to ${formatMoney(home.paid.rest)}, goes on where it stopped.` : 'A part of it is still to pay, so the seller says yes first. Then the home is live, with nothing new to pay.'}</p>}
            {!home.ready && <p className="mt-1 font-medium text-bad">Still needed: {home.missing.join('. ')}</p>}
            {waits ? <Button className="mt-4 w-full sm:w-auto" disabled={!home.ready} busy={busy} busyText="Asking" onClick={() => router.post('/publish/seller', { homes: [home.id] }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{home.seller?.asked ? 'Ask the seller again' : 'Ask the seller'}</Button>
                : <Button className="mt-4 w-full sm:w-auto" disabled={!home.ready} busy={busy} busyText="One moment" onClick={() => router.post(`/publish/${home.id}/again`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Put it on the site, nothing new to pay</Button>}
        </Card></div>
    );
}
