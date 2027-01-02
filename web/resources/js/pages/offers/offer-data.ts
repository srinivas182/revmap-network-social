import type { Buyer, Common, Legal as SavedLegal, More, Version } from './parts';

export type Legal = { firm: string; name: string; email: string; phone: string; reference: string; street: string; suburb: string; postcode: string; state: string };
export type Loan = { needs: boolean | null; spoke: boolean | null; sum: string; lender: string; days: string; date: string | null; broker: string; brokerEmail: string; brokerPhone: string };
export type Data = { price: string; deposit: string; days: string; conditions: string[]; words: string; papers: File[]; legal: Legal; agree: boolean; agreement: string; buyers: Buyer[]; loan: Loan; fixed: string | null; exchange: string; exchangeDays: string; day: string; possession: string; flexible: boolean; goods: string; special: string };
export type Draft = { price?: number | null; deposit?: number | null; days?: number | null; conditions?: string[]; words?: string | null; legal?: SavedLegal | null; more?: More | null };
export type Me = { name: string; email: string; phone: string | null; lives: { address: string; suburb: string; state: string; postcode: string } | null };
export type Part = 'live' | 'buyers' | 'finance' | 'deposit' | 'conditions' | 'legal';

const text = (value: string | number | null | undefined) => (value === null || value === undefined ? '' : String(value));
export const digits = (value: string, most = 9) => value.replace(/\D/g, '').slice(0, most);
const whole = (value: string) => (value === '' ? null : Number(value));
export const nobody: Buyer = { for: 'person', first: '', middle: '', last: '', email: '', phone: '', address: '', suburb: '', state: '', postcode: '', company: '', abn: '', docType: '', docNumber: '' };
export const noLegal: Legal = { firm: '', name: '', email: '', phone: '', reference: '', street: '', suburb: '', postcode: '', state: '' };
const filled = <Shape extends object>(empty: Shape, some: object | null | undefined): Shape => ({ ...empty, ...Object.fromEntries(Object.entries(some ?? {}).filter(([key]) => key in empty).map(([key, value]) => [key, value ?? ''])) });

/** Which step holds the box with this error. */
export const partOf = (key: string): Part => (key.startsWith('more.buyers') || key.startsWith('papers') ? 'buyers' : key.startsWith('more.loan') ? 'finance' : ['price', 'deposit', 'days'].includes(key) || key.startsWith('more.deposit') || key.startsWith('more.settle') ? 'deposit' : key.startsWith('conditions') || key.startsWith('more.texts') || key === 'words' ? 'conditions' : key.startsWith('legal') || key.startsWith('agree') ? 'legal' : 'live');

export function startOffer(round: Common['round'], me: Me, draft: Draft | null, old: { legal: SavedLegal | null; details: More | null } | null, last: Version | undefined, agreement: string): Data {
    const more = draft?.more ?? old?.details ?? {};
    const [first = '', ...rest] = me.name.split(' ');
    const { loan = {}, deposit = {}, settle = {}, texts = {} } = more;
    const sum = deposit?.sum ?? (last === undefined && draft === null ? round.depositSum : null);
    return {
        price: text(draft?.price ?? (last ? last.price / 100 : '')), deposit: text(draft?.deposit ?? last?.deposit ?? round.terms.deposit), days: text(draft?.days ?? last?.days ?? round.terms.days), conditions: draft?.conditions ?? last?.conditions ?? [], words: draft?.words ?? last?.words ?? '', papers: [], agree: false, agreement,
        legal: filled(noLegal, draft?.legal ?? old?.legal), buyers: more.buyers?.length ? more.buyers.map((one) => filled(nobody, one)) : [{ ...nobody, for: 'me', first, last: rest.join(' '), email: me.email, phone: me.phone ?? '', ...me.lives }],
        loan: { needs: loan?.needs ?? (last ? last.conditions.includes('finance') : null), spoke: loan?.spoke ?? null, sum: text(loan?.sum), lender: text(loan?.lender), days: text(loan?.days), date: loan?.date ?? null, broker: text(loan?.broker), brokerEmail: text(loan?.brokerEmail), brokerPhone: text(loan?.brokerPhone) },
        fixed: sum === null || sum === undefined ? null : text(sum), exchange: text(deposit?.exchange), exchangeDays: text(deposit?.days), day: text(settle?.day), possession: text(settle?.possession), flexible: settle?.flexible ?? false, goods: text(texts?.goods), special: text(texts?.special),
    };
}

/** The form as the server reads it. An empty box is null. */
export function toOffer(all: Data, asksLoan: boolean, isInterest: boolean) {
    const { loan } = all;
    const needs = asksLoan ? loan.needs : null;
    // The day of settlement and the number of days say the same thing.
    const days = all.day ? Math.max(7, Math.min(365, Math.round((new Date(`${all.day}T12:00:00`).getTime() - Date.now()) / 86_400_000))) : whole(all.days);
    const hasLegal = Object.values(all.legal).some((one) => one.trim() !== '');
    return {
        price: whole(all.price), deposit: whole(all.deposit), days, conditions: all.conditions.filter((one) => one !== 'finance' || !asksLoan), words: all.words || null, legal: hasLegal && !isInterest ? Object.fromEntries(Object.entries(all.legal).map(([key, value]) => [key, value || null])) : null, agree: all.agree, agreement: all.agreement, papers: all.papers,
        more: {
            buyers: all.buyers.map((one) => Object.fromEntries(Object.entries(one).map(([key, value]) => [key, value || null]))),
            loan: needs === null ? null : needs ? { needs, spoke: loan.spoke, sum: whole(loan.sum), lender: loan.lender || null, days: loan.date === null ? whole(loan.days) : null, date: loan.date || null, broker: loan.broker || null, brokerEmail: loan.brokerEmail || null, brokerPhone: loan.brokerPhone || null } : { needs },
            deposit: { sum: all.fixed === null ? null : whole(all.fixed), exchange: whole(all.exchange), days: whole(all.exchangeDays) }, settle: { day: all.day || null, possession: all.possession || null, flexible: all.flexible }, texts: { goods: all.goods || null, special: all.special || null, comments: all.words || null },
        },
    };
}

/** What is missing in one step, by the name of its box. Empty: go on. */
export function gapsOf(part: Part, all: Data, with_: { asksLoan: boolean; needsId: boolean; isSerious: boolean; isInterest: boolean; least: number | null; money: (cents: number) => string }): Record<string, string> {
    const out: Record<string, string> = {};
    const need = (key: string, value: string, words: string) => { if (value.trim() === '') out[key] = words; };
    if (part === 'buyers') {
        all.buyers.forEach((one, at) => {
            const box = (key: keyof Buyer, words: string) => need(`more.buyers.${at}.${key}`, one[key], words);
            box('first', 'Type the first name.'); box('last', 'Type the last name.'); box('email', 'Type the email.'); box('phone', 'Type the mobile.');
            box('address', 'Type the street address.'); box('suburb', 'Choose the suburb.'); box('state', 'Choose the state.'); if (one.suburb) box('postcode', 'Type the postcode.');
            if (one.for === 'company') box('company', 'Type the company name.');
        });
        if (with_.needsId && all.papers.length === 0) out.papers = 'Add a photo of the document.';
    }
    if (part === 'finance' && with_.asksLoan) {
        if (all.loan.needs === null) out['more.loan.needs'] = 'Choose yes or no.';
        if (all.loan.needs) {
            if (all.loan.spoke === null) out['more.loan.spoke'] = 'Choose yes or no.';
            need('more.loan.sum', all.loan.sum, 'Type the loan amount.'); need('more.loan.lender', all.loan.lender, 'Type the lender.');
            if (all.loan.date === null) need('more.loan.days', all.loan.days, 'Type the number of days.'); else need('more.loan.date', all.loan.date, 'Choose the day.');
        }
    }
    if (part === 'deposit') {
        if (with_.isInterest) {
            const one = all.buyers[0];
            need('more.buyers.0.first', one?.first ?? '', 'Type the first name.'); need('more.buyers.0.last', one?.last ?? '', 'Type the last name.'); need('more.buyers.0.email', one?.email ?? '', 'Type the email.'); need('more.buyers.0.phone', one?.phone ?? '', 'Type the mobile.');
        }
        const price = Number(all.price || 0);
        if (price < 1000) out.price = 'Type the whole price, such as 640,000.';
        else if (with_.least !== null && price * 100 < with_.least) out.price = `Your price cannot go down. It was ${with_.money(with_.least)}.`;
        if (!with_.isInterest) {
            if (all.fixed !== null) { need('more.deposit.sum', all.fixed, 'Type the deposit.'); if (Number(all.fixed) > price && price > 0) out['more.deposit.sum'] = 'The deposit is more than the price.'; }
            else { need('deposit', all.deposit, 'Type the percentage.'); if (Number(all.deposit) > 100) out.deposit = 'Up to 100%.'; }
        }
    }
    if (part === 'legal' && with_.isSerious) { need('legal.firm', all.legal.firm, 'Type the company.'); need('legal.email', all.legal.email, 'Type the email.'); need('legal.phone', all.legal.phone, 'Type the phone number.'); }
    return out;
}
