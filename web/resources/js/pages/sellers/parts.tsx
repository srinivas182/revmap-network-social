import type { Tone } from '@/ui/tone';

export type SoldHome = { id: number; address: string; status: string; statusLabel: string; isDraft: boolean; isLive: boolean; isEnded: boolean; price: string; photo: string | null; photos: number; link: string | null; byOwner: boolean; missing: string[]; needsPackage: boolean; askedToPay: boolean; isRental: boolean; days: number | null };
export type Numbers = { people: number; questions: number; shares: number; brought: number; saves: number; booked: number; came: number; liked: number; waiting: number; all: number };

/** Where a card stands: the badge, and what the person does next. */
export const steps: Record<string, [string, Tone, string]> = {
    private: ['Private', 'plain', 'Open'], checking: ['SRE checks', 'info', 'Open'], papers: ['Paper needed', 'warn', 'Send it'], choose: ['Choose how', 'good', 'Choose'], asked: ['Agents asked', 'info', 'Open'], answers: ['Answers here', 'good', 'Compare'], draft: ['Being prepared', 'info', 'Open'], live: ['Live', 'good', 'See it live'], sold: ['Sold', 'good', 'Open'], let: ['Let', 'good', 'Open'],
};

export const dollars = (value: number) => `$${new Intl.NumberFormat('en-AU').format(Math.round(value))}`;
/** Such as $520 a week, or $52,000 a year for a shop. */
export const rentWords = (rent: number, isYear: boolean) => `${dollars(rent)} a ${isYear ? 'year' : 'week'}`;
export const weeksWords = (weeks: number) => (weeks === 0 ? 'No fee to find a tenant' : `${weeks} ${weeks === 1 ? 'week' : 'weeks'} of rent to find a tenant`);
export const people = (value: number, one = 'person', many = 'people') => `${new Intl.NumberFormat('en-AU').format(value)} ${value === 1 ? one : many}`;
