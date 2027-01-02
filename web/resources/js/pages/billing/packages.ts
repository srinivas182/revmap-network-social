export type PriceRow = { upto?: number | null; amount?: number; list?: number; social?: number; /** Basic: so many percent less than the normal package. */ less?: number; postcode?: string | null };
export type Rule = { campaign: string | null; first: number; days: number; kinds: string[]; credits: number; endsFree: boolean; gift: number | null; open?: number ; for?: string | null };
export type Seen = 'boost' | 'featured' | 'early';
export type Product = { id: number; kind: 'listing' | 'credits' | 'advert' | 'offers' | Seen; name: string; summary: string | null; points: string[]; rule: Rule; words: string; on: boolean; sold: number; taken: number; now: number | null; prices: { id: number; from: string; rows: PriceRow[] }[] };
export type Campaign = { value: string; label: string; rental: boolean; /** Basic: paid once, and its price follows the normal package. */ plain: boolean; byDay: boolean };

export const seenNames: Record<Seen, string> = { boost: 'Boost', featured: 'Featured', early: 'Early Access' };
export const isSeen = (kind: string): kind is Seen => kind in seenNames;
/** Has a line for each price of a home, a line for each postcode, or one price. */
export const shape = (kind: Product['kind']): 'homes' | 'postcodes' | 'one' => (kind === 'listing' ? 'homes' : kind === 'advert' || kind === 'featured' ? 'postcodes' : 'one');

/** What someone types in the price table: words, because a half-typed number is not a number yet. */
export type Line = { mark: string; fee: string; social: string };
export const empty: Line = { mark: '', fee: '', social: '' };
export const toLines = (rows: PriceRow[]): Line[] => rows.map((row) => ({ mark: String(row.postcode ?? row.upto ?? ''), fee: String(row.amount !== undefined ? row.amount / 100 : (row.list ?? '')), social: row.social === undefined ? '' : String(row.social) }));

/** The text that the server reads, one line for each price. Empty lines are left out. */
export const toTable = (lines: Line[], how: 'homes' | 'postcodes' | 'one', percent: boolean) => lines.filter((one) => one.mark !== '' || one.fee !== '' || one.social !== '')
    .map((one) => [...(how === 'one' || (how === 'postcodes' && one.mark === '') ? [] : [one.mark || '0']), one.fee || 'x', ...(percent && how === 'homes' ? [one.social || '0'] : [])].join('\t')).join('\n');

const number = (words: string) => Number(words.replace(/[$,%\s]/g, ''));

/** What a customer pays for a home of this price, in dollars. The same rule as the server: the first line that is high enough, or the last. */
export function fee(lines: Line[], home: number, percent: boolean, byDay: boolean): number | null {
    const known = lines.filter((one) => one.mark !== '' && one.fee !== '' && !Number.isNaN(number(one.mark)) && !Number.isNaN(number(one.fee))).sort((one, two) => number(one.mark) - number(two.mark));
    const line = known.find((one) => home <= number(one.mark)) ?? known.at(-1);
    if (!line || !(home > 0)) return null;
    if (!percent) return number(line.fee);
    return Math.round((((byDay ? home : number(line.mark)) * (number(line.fee) + number(line.social || '0'))) / 100) * 100) / 100;
}

/** Copied from Excel: columns with a tab or some spaces between them. */
export const pasted = (text: string): Line[] => text.trim().split(/\r?\n/).map((line) => line.replace(/[$,%]/g, '').trim().split(/\t|;|\s+/)).filter((cells) => cells.length > 0 && cells[0] !== '' && !Number.isNaN(Number(cells[0]))).map(([mark = '', fee = '', social = '']) => (fee === '' ? { mark: '', fee: mark, social: '' } : { mark, fee, social }));
