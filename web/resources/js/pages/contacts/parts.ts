export type Row = { id: number; name: string; email: string | null; phone: string | null; company: string | null; suburb: string | null; tags: string[]; agree: Agree; agent: string | null };
export type Agree = 'yes' | 'client' | 'ask' | 'no';
export type Whole = Row & {
    address: string | null; agentId: number | null; listingId: number | null; birthday: string | null; boughtOn: string | null; soldOn: string | null; appraisedOn: string | null; leaseFrom: string | null; leaseUntil: string | null; until: string | null;
    wish: { suburbs?: string[]; most?: number | null; beds?: number | null } | null; notes: { id: number; words: string; by: string | null; at: string }[];
};
export type Choices = { team: Record<string, string>; homes: Record<string, string>; tagWords: string[]; rents: boolean; agree: Record<Agree, string> };
export type Found = { total: number; skipped: number; no: number; has: { label: string; value: number }[]; some: { name: string; email: string | null; phone: string | null; tags: string[] }[] };

/** What WhatsApp wants: only digits, with the country in front. */
export const whatsApp = (phone: string) => `https://wa.me/${phone.replace(/\D/g, '').replace(/^0(?=[2-478]\d{8}$)/, '61')}`;
