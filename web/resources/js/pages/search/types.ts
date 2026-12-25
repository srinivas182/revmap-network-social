export type Card = {
    id: number; address: string; suburb: string; price: string; status: string; statusLabel: string; headline: string | null; beds: number | null; baths: number | null; cars: number | null; land: number | null;
    kind: string | null; agency: string; agent: string | null; bonus: number | null; photos: string[]; photoCount: number; slug: string; agencyLogo: string | null; colour: string | null; agentPhoto: string | null; visit?: string | null; mark?: string | null;
};
export type Filters = {
    market: string; places?: string[]; kinds?: string[]; types?: string[]; not?: string[]; min?: number; max?: number; beds?: number; baths?: number; cars?: number; land?: number;
    features?: string[]; words?: string[]; area?: string; school?: string; visits?: boolean; unpriced?: boolean; sort?: string;
};

/** The same filters always make the same address, so a search can be shared or kept. */
export function toQuery(filters: Partial<Filters>, more: Record<string, string | number> = {}): string {
    const query = new URLSearchParams();
    for (const [key, value] of Object.entries({ ...filters, ...more })) {
        if (value === undefined || value === null || value === '' || value === false || (Array.isArray(value) && value.length === 0)) continue;
        query.set(key, Array.isArray(value) ? value.join(',') : value === true ? '1' : String(value));
    }
    return query.toString();
}

const money = new Intl.NumberFormat('en-AU');
export const dollars = (sum: number) => (sum >= 1_000_000 ? `$${+(sum / 1_000_000).toFixed(2)}m` : sum >= 10_000 ? `$${+(sum / 1000).toFixed(0)}k` : `$${money.format(sum)}`);
export const landSize = (m2: number) => (m2 >= 10_000 ? `${money.format(+(m2 / 10_000).toFixed(1))} ha` : `${money.format(m2)} m²`);
