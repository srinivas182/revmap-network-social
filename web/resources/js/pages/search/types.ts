export type Card = {
    id: number; address: string; suburb: string; price: string; status: string; statusLabel: string; headline: string | null; beds: number | null; baths: number | null; cars: number | null; land: number | null;
    kind: string | null; agency: string; agent: string | null; bonus: number | null; photos: string[]; photoCount: number; slug: string; agencyLogo: string | null; colour: string | null; agentPhoto: string | null; visit?: string | null; large?: boolean; /** A Basic package. */ small?: boolean; /** The first features, with a sign on a small card. */ signs?: string[]; /** It has a price guide (Statement of Information). */ guide?: boolean; mark?: string | null; wishes?: string[]; /** The campaign that takes offers for this home now. */ offer?: number; /** When its offers close. */ offerEnds?: string;
};
export type Filters = {
    market: string; places?: string[]; kinds?: string[]; types?: string[]; not?: string[]; min?: number; max?: number; beds?: number; baths?: number; cars?: number; land?: number;
    features?: string[]; words?: string[]; area?: string; school?: string; visits?: boolean; unpriced?: boolean; sort?: string; days?: number; snb?: boolean;
    exact?: string[]; landmax?: number; floor?: number; floormax?: number; age?: string; method?: string; firm?: boolean; box?: string; /** One of the features is enough. The site says so when no home has them all. */ some?: boolean; /** Homes in Early Access, for a person who may open them. */ early?: boolean;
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

export const orders: [string, string][] = [['featured', 'Featured'], ['new', 'Newest to Oldest'], ['boosted', 'Boosted (Latest to Oldest)'], ['old', 'Oldest to Newest'], ['low', 'Price (Lowest-Highest)'], ['high', 'Price (Highest-Lowest)'], ['visit', 'Next inspection']];
export const markets: [string, string][] = [['buy', 'Buy'], ['rent', 'Rent'], ['let', 'Let'], ['sold', 'Sold']];
/** A farm is bought, not rented. */
export const marketsOf = (family: string) => (family === 'rural' ? markets.filter(([key]) => key === 'buy' || key === 'sold') : markets);
export const listed: [string, string][] = [['', 'Any time'], ['7', 'Last 7 Days'], ['30', 'Last 30 Days'], ['60', 'Last 60 Days']];
export const sums = { sale: [200, 300, 400, 500, 600, 700, 800, 900, 1000, 1250, 1500, 2000, 3000, 5000].map((k) => k * 1000), rent: [250, 300, 350, 400, 450, 500, 550, 600, 700, 800, 1000, 1500] };
/** The kinds as people see them on the website. Land and holiday homes stand with Residential, a business with Commercial. */
export const families: [string, string, string[]][] = [['residential', 'Residential', ['residential', 'land', 'holiday']], ['commercial', 'Commercial', ['commercial', 'business']], ['rural', 'Rural', ['rural']]];
export const familyOf = (kinds: string[] | undefined) => families.find(([, , all]) => (kinds ?? []).some((one) => all.includes(one)))?.[0] ?? 'residential';

export type FeatureGroup = { label: string; items: string[] };
export const MOST_WISHES = 6;

/** The types under the names of the website. One name can stand for more than one type of a CRM. */
const residential: [string, string[]][] = [
    ['Acreage semi-rural', ['Acreage']], ['Apartment / Unit', ['Apartment', 'Unit', 'Flat', 'Studio']], ['Block of Units', ['Block of units']], ['Duplex Semi-detached', ['Duplex']], ['House', ['House']], ['Land', ['Residential land', 'Commercial land']],
    ['Residential Other', ['Other']], ['Retirement Living', ['Retirement']], ['Serviced Apartment', ['Serviced apartment']], ['Townhouse', ['Townhouse', 'Terrace']], ['Villa', ['Villa']], ['Warehouse Living', ['Warehouse conversion']],
];
export const typesOf = (family: string, all: Record<string, string[]>): [string, string[]][] =>
    family === 'residential' ? residential : [...new Set(families.find(([key]) => key === family)?.[2].flatMap((kind) => all[kind] ?? []) ?? [])].map((one) => [one, [one]]);

/** Only sums that still make sense beside the other one, and always the one that is chosen. */
export function sumsFor(all: number[], edge: 'min' | 'max', other: number | undefined, mine: number | undefined): number[] {
    const fit = other === undefined ? all : all.filter((sum) => (edge === 'min' ? sum <= other : sum >= other));
    return [...new Set([...fit, ...(mine === undefined ? [] : [mine])])].sort((a, b) => a - b);
}
export const lands = [300, 500, 700, 1000, 2000, 4000, 10_000, 40_000, 100_000, 400_000];
export const floors = [50, 100, 150, 200, 300, 500, 1000, 2000, 5000, 10_000];
