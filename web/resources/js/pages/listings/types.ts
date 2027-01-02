export type Photo = { id: number; kind: 'photo' | 'floorplan'; status: 'waiting' | 'ready' | 'failed'; caption: string | null; /** Such as Kitchen. */ room?: string | null; /** AI chose the room, and nobody looked yet. */ byAi?: boolean; /** What AI would write under it. */ hint?: string | null; error: string | null; width: number | null; height: number | null; urls: { s: string; m: string; l: string } | null };
export type Listing = {
    guide: { name: string; on: string; link: string } | null; /** In Victoria an agent must add one. */ needsGuide: boolean;
    id: number; kind: string; category: string | null; is_rental: boolean; unit: string | null; street_number: string | null; street: string | null; suburb: string | null; state: string | null; postcode: string | null; show_address: boolean;
    price: number | null; price_text: string | null; show_price: boolean; show_costs: boolean; rent_week: number | null; bond: number | null; available_on: string | null; beds: number | null; baths: number | null; cars: number | null; land_m2: number | null; building_m2: number | null; rooms: Record<string, number | null> | null; is_new: boolean | null;
    headline: string | null; description: string | null; features: string[]; video_url: string | null; tour_url: string | null; sold_price: number | null; bonus?: number | null; notes: string[];
    terms: Record<string, string | number>; authority: string | null; auction_on: string | null;
    status: string; statusLabel: string; address: string; priceLabel: string; fromCrm: boolean; byOwner: boolean; missing: string[]; gaps: { field: string; step: string; words: string }[]; photosNeeded: number; agent: string | null; soldOn?: string | null; media: Photo[]; visits: { id: number; start: string; end: string }[]; publishedAt: string | null; changedAt: string;
};
export type Options = { kinds: { key: string; label: string; categories: string[]; rooms: boolean }[]; states: string[]; features: { label: string; items: string[] }[]; rooms: Record<string, string>; authorities: Record<string, string>; leases: Record<string, string> };
export type StatusCount = { key: string; label: string; value: number };
