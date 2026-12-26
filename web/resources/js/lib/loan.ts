/** What a loan costs when it is paid back in equal parts each month. Rates in percent, sums in dollars. */
export type Loan = { monthly: number; interest: number; months: number; owed: number[] };

export function loan(sum: number, rate: number, years: number, extra = 0): Loan {
    const months = Math.round(years * 12);
    const each = rate / 100 / 12;
    const monthly = sum <= 0 || months <= 0 ? 0 : each === 0 ? sum / months : (sum * each) / (1 - (1 + each) ** -months);
    let left = Math.max(0, sum);
    let interest = 0;
    let used = 0;
    const owed = [left];
    while (left > 0.005 && used < months) {
        const cost = left * each;
        interest += cost;
        left = Math.max(0, left + cost - monthly - extra);
        used += 1;
        if (used % 12 === 0 || left <= 0.005) owed.push(left);
    }
    return { monthly, interest, months: used, owed };
}

export const every = { month: ['each month', 1], fortnight: ['every two weeks', 12 / 26], week: ['each week', 12 / 52] } as const;
