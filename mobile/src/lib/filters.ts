import type { Filters } from './types';

export const list = (value: unknown): string[] => (Array.isArray(value) ? value.map(String) : typeof value === 'string' && value !== '' ? value.split(',') : []);
/** Filters come from a link, a saved search or the server. All three end in one form. */
export const toFilters = (raw: Record<string, unknown>): Filters => {
    const number = (key: string) => (raw[key] ? { [key]: Number(raw[key]) } : {});
    const many = (key: string) => (list(raw[key]).length > 0 ? { [key]: list(raw[key]) } : {});
    return { market: typeof raw.market === 'string' ? raw.market : 'buy', ...many('places'), ...many('kinds'), ...many('types'), ...many('not'), ...many('features'), ...many('words'), ...number('min'), ...number('max'), ...number('beds'), ...number('baths'), ...number('cars'), ...number('land'), ...(raw.visits ? { visits: true } : {}), ...(raw.unpriced ? { unpriced: true } : {}), ...(raw.sort ? { sort: String(raw.sort) } : {}), ...(raw.school ? { school: String(raw.school) } : {}), ...(raw.area ? { area: String(raw.area) } : {}) };
};
