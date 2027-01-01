import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatMoney } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { BedDouble, Check, Rocket, Star } from '@/ui/icons';
import { TextButton } from '@/ui/text-button';
import { dayWords } from './days';
import { StayHead, stayButton } from './parts';

type Plan = { status: 'free' | 'active' | 'late' | 'unpaid' | 'paused' | 'over'; cycle: 'month' | 'year'; until: string; left: number; kept: number; stops: boolean };
type One = { id: number; name: string; place: string; photo: string | null; status: string; plan: Plan | null; featured: string | null; boost: number; boosted: string | null; rank: { at: number; of: number; next: number | null } | null };
type Props = { isOn: boolean; week: number; weeks: number; free: string; month: number; year: number; feature: number; stays: One[] };
const many = (days: number) => `${days} ${days === 1 ? 'day' : 'days'}`;

/** What an owner pays for each home, and how to lift one higher. */
export default function StayFees({ isOn, week, weeks, free, month, year, feature, stays }: Props) {
    return (
        <>
            <Head title="Fees and boost" />
            <StayHead title="Fees and boost">{`${formatMoney(week)} a week for each home${weeks > 1 ? `, paid every ${weeks} weeks` : ''}. Never a part of a booking.`}</StayHead>
            {!isOn && <div className="mb-4"><Notice>Paying is not open yet. Your homes stay on the site, and nobody asks you for money.</Notice></div>}
            {stays.length === 0 ? <section className="rounded-3xl bg-surface p-8 text-center shadow-sm"><span className="mx-auto grid size-16 place-items-center rounded-3xl bg-stay-soft text-stay"><BedDouble size={34} aria-hidden /></span><p className="mt-3 text-lg">Nothing to pay. {free === '0 weeks' ? 'You pay when a home goes on the site.' : `When a home goes on the site, the first ${free} are free.`}</p></section> : <ul className="grid gap-5">{stays.map((one) => <li key={one.id}><Home one={one} {...{ isOn, week, weeks, free, month, year, feature }} /></li>)}</ul>}
            <p className="mt-6 text-ink-soft">Prices with GST. Your <Link href="/billing" className="font-medium text-stay-dark underline">invoices</Link> are in one place.</p>
        </>
    );
}

function Home({ one, isOn, week, weeks, month, year, feature }: { one: One } & Omit<Props, 'stays'>) {
    const [open, setOpen] = useState<'pay' | 'boost' | 'feature' | 'pause' | null>(null);
    const form = useForm<{ what: string; add: number }>({ what: 'month', add: 20 });
    const plan = one.plan;
    const time = weeks === 1 ? 'one week' : `${weeks} weeks`;
    const every = weeks === 1 ? 'week' : `${weeks} weeks`;
    const pay = (what: string) => { form.transform((data) => ({ ...data, what })); form.post(`/host/stays/${one.id}/pay`, { preserveScroll: true }); };
    const turn = (on: boolean) => router.put(`/host/stays/${one.id}/turn`, { on }, { preserveScroll: true, onSuccess: () => setOpen(null) });
    const isLive = one.status === 'live';
    const line = !plan ? 'It has no fee yet.' : one.status === 'off' ? (plan.kept > 0 ? `Paused. ${many(plan.kept)} wait for you.` : 'Paused. It costs nothing.') : plan.status === 'unpaid' ? 'Hidden until it is paid.' : plan.status === 'late' ? 'Please pay now. Guests still see it.' : plan.stops ? `Stops on ${dayWords(plan.until)}.` : plan.status === 'free' ? `Free until ${dayWords(plan.until)}, ${many(Math.max(0, plan.left))} left.` : `Paid until ${dayWords(plan.until)}. Then ${formatMoney(plan.cycle === 'year' ? year : month)} from the same card.`;
    const errors = form.errors.what && <p role="alert" className="mt-3 font-medium text-bad">{form.errors.what}</p>;
    const lift = form.data.add + one.boost;
    return (
        <section aria-label={one.name} className={`rounded-3xl bg-surface p-4 shadow-sm sm:p-5 ${one.featured ? 'ring-3 ring-stay' : ''}`}>
            <div className="flex flex-wrap items-center gap-4">{one.photo && <img src={one.photo} alt="" loading="lazy" className="h-20 w-30 shrink-0 rounded-2xl object-cover" />}<div className="min-w-0 flex-1 basis-56"><h2 className="text-xl leading-tight font-bold">{one.name}</h2><p className="text-ink-soft">{one.place}</p><p className={`mt-1 font-medium ${plan?.status === 'unpaid' || plan?.status === 'late' ? 'text-bad' : ''}`}>{line}</p></div>
                <div className="flex flex-wrap gap-2 max-sm:w-full [&>*]:max-sm:flex-1">{(isLive || one.status === 'unpaid') && plan && !(plan.status === 'active' && plan.cycle === 'year') && <Button className={stayButton} disabled={!isOn} onClick={() => setOpen('pay')}>{plan.status === 'unpaid' || plan.status === 'late' ? 'Pay now' : plan.status === 'active' ? 'Pay by the year' : 'Choose how to pay'}</Button>}{isLive && <Button look="line" className="min-h-13 rounded-2xl!" onClick={() => setOpen('pause')}>Pause</Button>}{one.status === 'off' && <Button className={stayButton} onClick={() => turn(true)}>Bring it back</Button>}</div></div>
            {isLive && <div className="mt-4 grid gap-3 md:grid-cols-2">
                <div className="rounded-2xl bg-stay-soft p-4"><p className="flex items-center gap-2 text-lg font-bold"><Star size={20} aria-hidden className="text-stay" />Featured{one.featured && <Badge tone="good">Until {dayWords(one.featured)}</Badge>}</p><p className="mt-1">On top of the list for {time}, with a larger card and three more photos.</p><Button look="line" className="mt-3 min-h-12 w-full rounded-2xl! sm:w-auto" disabled={!isOn} onClick={() => setOpen('feature')}>{one.featured ? `${time.replace('one', 'One')} more` : `Feature it for ${formatMoney(feature)}`}</Button></div>
                <div className="rounded-2xl bg-canvas p-4"><p className="flex items-center gap-2 text-lg font-bold"><Rocket size={20} aria-hidden className="text-stay" />Boost{one.boosted && <Badge tone="good">${one.boost} until {dayWords(one.boosted)}</Badge>}</p><p className="mt-1">{one.rank ? `Now number ${one.rank.at} of ${one.rank.of} in this town. ` : ''}Add any amount for {time}. More stands higher.</p><Button look="line" className="mt-3 min-h-12 w-full rounded-2xl! sm:w-auto" disabled={!isOn} onClick={() => setOpen('boost')}>{one.boost > 0 ? 'Add more' : 'Boost it'}</Button></div>
            </div>}
            {plan?.status === 'active' && isLive && <p className="mt-2"><TextButton onClick={() => router.post(`/host/stays/${one.id}/stop`, { stops: !plan.stops }, { preserveScroll: true })}>{plan.stops ? 'Go on after all' : 'Stop after the paid days'}</TextButton></p>}
            <Dialog title="Keep it on the site" open={open === 'pay'} onClose={() => setOpen(null)}><p className="mb-4">{one.name}. {plan && plan.left > 0 ? `The ${many(plan.left)} that are left are yours. The new time starts after them.` : 'It is on the site at once.'}</p><div className="grid gap-3">{([['month', `Every ${every}`, month, `${formatMoney(week)} a week, from the same card. Stop any day.`], ['year', 'By the year', year, `You save ${formatMoney(week * 52 - year)}.`]] as const).filter(([key]) => !(plan?.status === 'active' && key === 'month')).map(([key, name, cents, words]) => <button key={key} type="button" disabled={form.processing} onClick={() => pay(key)} className="flex min-h-18 items-center justify-between gap-4 rounded-2xl border-2 border-line p-4 text-left hover:border-stay hover:bg-stay-soft"><span><strong className="block text-lg">{name}</strong><span className="text-ink-soft">{words}</span></span><strong className="text-2xl">{formatMoney(cents)}</strong></button>)}</div>{errors}<p className="mt-4 flex items-start gap-2 text-ink-soft"><Check size={18} aria-hidden className="mt-1 shrink-0 text-good" />You keep every cent of your bookings.</p></Dialog>
            <Dialog title="Feature it" open={open === 'feature'} onClose={() => setOpen(null)}><p>{one.name} stands on top for {time}, with a larger card. With your fee that is {formatMoney((month + feature) / weeks)} a week.</p><p className="mt-3">After that it is a standard home again. Nothing is paid by itself. If you pause your home, the featured place ends.</p>{errors}<Button className={`${stayButton} mt-5 w-full`} busy={form.processing} onClick={() => pay('feature')}>Pay {formatMoney(feature)}</Button></Dialog>
            <Dialog title="Boost it" open={open === 'boost'} onClose={() => setOpen(null)}><p>Homes with a higher boost stand above others, under the featured ones. It lasts {time}, and nothing is paid by itself.</p>{one.boosted && <p className="mt-2 font-medium">Your ${one.boost} run until {dayWords(one.boosted)}. What you add now counts until the same day.</p>}<fieldset className="mt-4"><legend className="mb-2 font-semibold">Add</legend><div className="grid grid-cols-4 gap-2">{[10, 20, 50, 100].map((sum) => <button key={sum} type="button" aria-pressed={form.data.add === sum} onClick={() => form.setData('add', sum)} className="min-h-12 rounded-2xl border border-line-strong font-bold aria-pressed:border-stay aria-pressed:bg-stay aria-pressed:text-white">${sum}</button>)}</div><label className="mt-3 flex items-center gap-3">Or your own: $<input inputMode="numeric" aria-label="Your own amount in dollars" value={form.data.add || ''} onChange={(event) => form.setData('add', Number(event.target.value.replace(/\D/g, '').slice(0, 4)))} className="min-h-12 w-28 rounded-xl border border-line-strong px-3 text-lg font-bold" /></label></fieldset>{one.rank?.next !== null && one.rank?.next !== undefined && <p className="mt-3 rounded-2xl bg-stay-soft p-3">{lift > one.rank.next ? 'With this you stand above the home before you now.' : `The home above you has $${one.rank.next}.`}</p>}{form.errors.add && <p role="alert" className="mt-3 font-medium text-bad">{form.errors.add}</p>}{errors}<Button className={`${stayButton} mt-5 w-full`} busy={form.processing} onClick={() => pay('boost')}>Pay ${form.data.add}</Button></Dialog>
            <Dialog title="Pause your home" open={open === 'pause'} onClose={() => setOpen(null)}><ul className="space-y-2.5">{[...(plan && plan.left > 0 ? [`Your ${many(plan.left)} are kept for when you come back.`] : []), 'You pay nothing while it is paused.', 'Guests do not see it.', ...(one.featured || one.boost > 0 ? ['Your featured place or boost ends now. It comes back as a standard home.'] : [])].map((words) => <li key={words} className="flex gap-2.5"><Check size={19} aria-hidden className="mt-0.5 shrink-0 text-stay" />{words}</li>)}</ul><Button className={`${stayButton} mt-5 w-full`} onClick={() => turn(false)}>Pause it</Button></Dialog>
        </section>
    );
}
