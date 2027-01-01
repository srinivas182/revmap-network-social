import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { dayWords, hourWords } from './days';
import { MonthPicker } from './month-picker';
import { dollars, stayButton } from './parts';

export type Trip = { arrive: string | null; leave: string | null; guests: number; nights: number };
export type Price = { nights: number; cleaning: number; total: number; now: number | null; off: number };
const Moon = () => <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor" aria-hidden><path d="M20 14.5A8.500 8.500 0 0 1 9.500 4a8.500 8.500 0 1 0 10.500 10.500z" /></svg>;
const End = ({ label, day, time }: { label: string; day: string | null; time: string }) => <span className="text-left"><span className="block text-sm text-ink-soft">{label}</span><strong className="block text-[1.05rem] whitespace-nowrap sm:text-xl">{day ? dayWords(day) : 'Choose'}</strong><span className="block text-sm text-ink-soft">{time}</span></span>;
export const guestWords = (many: number) => `${many} ${many === 1 ? 'guest' : 'guests'}`;

type Props = { trip: Trip; price: Price | null; from: number | null; arriveAt: string; leaveAt: string; most: number; leastNights: number; asksLonger: boolean; taken: ReadonlySet<string>; isFree: boolean; button: string; onBook: () => void };

/** The travel ticket: when, how many nights, and the whole price. Pressing the days opens the calendar. */
export function Ticket({ trip, price, from, arriveAt, leaveAt, most, leastNights, asksLonger, taken, isFree, button, onBook }: Props) {
    const [open, setOpen] = useState(false);
    const [pick, setPick] = useState(trip);
    const show = () => { setPick(trip); setOpen(true); };
    const use = () => { setOpen(false); router.get(window.location.pathname, { ...(pick.arrive && pick.leave ? { arrive: pick.arrive, leave: pick.leave } : {}), guests: pick.guests }, { preserveScroll: true, preserveState: true, replace: true, only: ['trip', 'price', 'isFree'] }); };
    const nights = trip.nights;
    const why = nights === 0 ? null : !isFree ? 'Some of these nights are taken.' : nights < leastNights ? `The owner lets it for ${leastNights} nights or more.` : trip.guests > most ? `There is room for ${guestWords(most)}.` : price === null ? (asksLonger && nights > 7 ? 'For more than 7 nights, ask the owner for a price.' : 'Ask the owner for a price.') : null;
    return (
        <div className="grid rounded-3xl bg-surface shadow-[0_14px_40px_rgb(19_37_68/0.15)] md:grid-cols-[1fr_auto]">
            <button type="button" onClick={show} aria-label="Change your days and guests" className="flex min-w-0 items-center gap-3 rounded-3xl p-4 hover:bg-stay-soft/50 sm:gap-5 sm:p-6">
                <End label="You arrive" day={trip.arrive} time={`from ${hourWords(arriveAt)}`} />
                <span className="relative min-w-14 flex-1 text-center text-stay"><span className="absolute inset-x-0 top-2 border-t-[2.5px] border-dashed border-stay/35" /><span className="relative inline-flex max-w-full flex-wrap justify-center gap-0.5 bg-surface px-1.5">{nights > 0 && nights <= 7 ? Array.from({ length: nights }, (_, one) => <Moon key={one} />) : <Moon />}</span><strong className="block text-sm">{nights === 0 ? 'Your days' : `${nights} ${nights === 1 ? 'night' : 'nights'}`}</strong><span className="block text-sm text-ink-soft">{guestWords(trip.guests)}</span></span>
                <End label="You leave" day={trip.leave} time={`by ${hourWords(leaveAt)}`} />
            </button>
            <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-dashed border-line-strong p-4 max-md:border-t-2 sm:p-6 md:border-l-2">
                <div className="min-w-0">{why ? <p role="status" className="max-w-56 font-medium">{why}</p> : price ? <><strong className="block text-[1.7rem] leading-tight">{dollars(price.total)}</strong><span className="block text-sm text-ink-soft">all in, for {guestWords(trip.guests)}</span>{price.now !== null && <span className="block text-sm text-ink-soft">{dollars(price.now)} to book now</span>}{price.off > 0 && <span className="block text-sm font-medium text-good">{dollars(price.off)} off for paying now</span>}</> : from !== null && <><span className="block text-sm text-ink-soft">from</span><strong className="block text-[1.7rem] leading-tight">{dollars(from)}</strong><span className="block text-sm text-ink-soft">a night</span></>}</div>
                {nights === 0 ? <Button className={`${stayButton} px-6 max-sm:w-full`} onClick={show}>Choose your days</Button> : why && !(price === null && isFree && nights >= leastNights && trip.guests <= most) ? <Button className={`${stayButton} px-6 max-sm:w-full`} onClick={show}>Change</Button> : <Button look="search" className="min-h-13 rounded-2xl! px-6 max-sm:flex-1" onClick={onBook}>{button}</Button>}
            </div>
            <Dialog title="When do you come?" open={open} onClose={() => setOpen(false)} wide>
                <MonthPicker arrive={pick.arrive} leave={pick.leave} taken={taken} onPick={(arrive, leave) => setPick({ ...pick, arrive, leave })} />
                <div className="mt-4 flex flex-wrap items-center justify-between gap-4 border-t border-line pt-4">
                    <div className="flex items-center gap-3"><span className="font-medium">Guests</span><button type="button" aria-label="One guest fewer" disabled={pick.guests <= 1} onClick={() => setPick({ ...pick, guests: pick.guests - 1 })} className="size-11 rounded-pill border border-line-strong text-xl disabled:opacity-40">−</button><output className="w-7 text-center text-lg font-bold">{pick.guests}</output><button type="button" aria-label="One guest more" disabled={pick.guests >= most} onClick={() => setPick({ ...pick, guests: pick.guests + 1 })} className="size-11 rounded-pill border border-line-strong text-xl disabled:opacity-40">+</button></div>
                    <Button className={`${stayButton} max-sm:w-full sm:min-w-52`} disabled={pick.arrive !== null && pick.leave === null} onClick={use}>{pick.arrive && pick.leave ? `${dayWords(pick.arrive)} to ${dayWords(pick.leave)}` : 'Show the price'}</Button>
                </div>
            </Dialog>
        </div>
    );
}
