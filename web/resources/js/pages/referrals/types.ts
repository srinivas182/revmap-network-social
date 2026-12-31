import type { Line } from './lines';

export type State = 'pending' | 'accepted' | 'rejected' | 'expired' | 'closed';
export type Said = { type?: string | null; value?: number | null; when?: string | null; tenure?: string | null };
export type Choices = Record<'types' | 'when' | 'tenure', Record<string, string>>;
export type Kind = { key: string; label: string; help: string; toSre: boolean };
export type Agent = { id: number; name: string; code: string | null; agency: string | null; agreement: string };
export type Invited = { name: string; email: string; phone: string | null };
export type Draft = { id: number; step: 'draft' | 'code'; kind: string; name: string; phone: string | null; email: string | null; street: string | null; suburb: string | null; state: string | null; postcode: string | null; words: string | null; details: Said | null; home_id: number | null; home_words: string | null; agent: Agent | null; invited: Invited | null };
type Row = { id: number; code: string; type: string; kind: string; toSre: boolean; home: string | null; lines: Line[]; proved: boolean; listing: number | null; name: string; place: string; phone: string | null; email: string | null; words: string | null; state: State; step: string; at: string };
export type Sent = Row & { submitted: boolean; mayChoose: boolean; agent: string | null; invited: boolean; why: string | null };
/** Who made the lead: a first name, the role and the member code. */
export type From = { name: string; role: string; code: string | null };
/** What this agent pays. agreed: the percentage was saved once, so nobody asks again. week: a commercial property that is let costs one week of rent. */
export type Costs = { rate: string | null; agreed: boolean; least: number; most: number; week: boolean };
export type Mine = Row & { from: From; until: string | null; lead: number | null; rate: string | null; fee: number | null; payer: string | null; bill: { cents: number; isPaid: boolean } | null };
/** Two agents with one name are told apart by the member code and the agency. */
export const agentWords = (one: { name: string; code?: string | null; agency: string | null }) => [one.code ? `${one.name} (${one.code})` : one.name, one.agency].filter(Boolean).join(', ');
