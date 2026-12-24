/* Version 1 of what the server gives. Its fields are fixed in shared/api/v1.json: they may grow, and never go away. */
export type Card = {
    id: number; slug: string; address: string; suburb: string; price: string; status: string; statusLabel: string; headline: string | null; beds: number | null; baths: number | null; cars: number | null; land: number | null;
    kind: string | null; agency: string; agent: string | null; bonus: number | null; photos: string[]; photoCount: number; visit: string | null; zone: string;
};
export type Filters = { market?: string; places?: string[]; types?: string[]; features?: string[]; words?: string[]; min?: number; max?: number; beds?: number; baths?: number; cars?: number; land?: number; visits?: boolean; unpriced?: boolean; sort?: string; area?: string } & Record<string, unknown>;
export type Homes = { homes: Card[]; total: number; countTo: number; page: number; perPage: number; unpriced: number; name: string; places: { slug: string; label: string }[]; filters: Filters; saved: number[]; types: Record<string, string[]>; features: string[] };
export type Time = { id: number; start: string; end: string };
export type Home = {
    gone: false; home: Card; market: 'buy' | 'rent' | 'sold' | 'let'; ended: boolean; description: string | null; features: string[]; building: number | null; photos: { small: string; large: string; caption: string | null }[]; plans: { small: string; large: string; caption: string | null }[];
    video: string | null; tour: string | null; times: Time[]; zone: string; auction: string | null; bond: number | null; available: string | null; soldOn: string | null; phone: string | null;
    agent: { id: number; name: string; photo: string | null } | null; agency: { name: string; logo: string | null; colour: string | null } | null; place: { lat: number; lng: number } | null; visits: { open: boolean; private: boolean };
    schools: { zoned: { name: string; about: string }[]; near: { name: string; about: string; km: number }[] }; link: string; similar: Card[]; saved: number[];
};
export type Gone = { gone: true; name: string; homes: Card[] };
export type Saved = { folders: { id: number; name: string; mine: boolean; owner: string; people: number; link: string | null; homes: { id: number; listing: number; note: string | null; by: string | null; card: Card | null }[] }[]; searches: { id: number; name: string; often: string; new: number; filters: Filters }[]; often: Record<string, string> };
export type Role = { id: string; key: string; label: string; agency: string | null; approved: boolean };
export type Me = { id: number; name: string; email: string; phone: string | null; role: Role | null; roles: Role[]; mustProtect: boolean; mayLeads: boolean; shareLink: string | null };
export type Start = {
    open: boolean; mine: boolean; oldest: string; on: { words: boolean; map: boolean; searchAlerts: boolean; ask: boolean; visits: boolean; messages: boolean; assistant: boolean; reports: boolean; push: boolean; rewards: boolean; wallet: boolean };
    map: { style: string | object } | null; links: { join: string; protect: string; terms: string; privacy: string; help: string; site: string };
};
export type Message = { id: number; key: string; side: string; isOurs: boolean; isMine: boolean; who: string | null; words: string | null; isGone: boolean; at: string; warn: boolean; home: Card | null; files: { id: number; name: string; size: number; isPicture: boolean; link: string }[] };
export type TalkLine = { id: number; kind: string; name: string; about: string; words: string | null; isOurs: boolean; at: string; isNew: boolean; waits: string | null };
export type Talk = { id: number; kind: string; side: string; name: string; about: string; isClosed: boolean; isBlocked: boolean; canBlock: boolean; hasOlder: boolean; seenTo: number; home: number | null; lead: number | null; messages: Message[] };
export type Talks = { talks: TalkLine[]; talk: Talk | null; replies: { id: number; title: string; words: string }[] };
export type News = { messages: Message[]; hasOlder: boolean; seenTo?: number; isClosed?: boolean; isBlocked?: boolean };
export type Visit = { token: string; address: string; home: number | null; host: string; start: string; end: string; zone: string; status: 'asked' | 'booked' | 'cancelled'; private: boolean; people: number; came: boolean; over: boolean; gap?: number | null; feedback: { like: string } | null };
export type Visits = { days: { day: string; stops: Visit[]; google: string | null; apple: string | null }[]; past: Visit[] };
export type Choices = { times: Time[]; slots: string[]; zone: string; minutes: number };
export type OneVisit = { visit: Visit & { reason: string | null; phone: string | null; directions: string }; choices: Choices | null };
export type Form = { to: string; agreement: string; name: string | null; email: string | null; phone: string | null };
export type Door = { open: false } | { open: true; address: string; host: string; agreement: string; person: { name: string | null; email: string | null; phone: string | null } };
export type AlertLine = { id: number; kind: string; title: string; words: string | null; at: string; isNew: boolean };
export type Alerts = { alerts: AlertLine[]; older: string | null; kinds: { key: string; label: string; about: string; push: boolean }[]; quiet: { from: string; to: string } };
export type Tone = 'good' | 'warn' | 'bad' | 'plain' | 'info';
export type Today = { firstName: string; kpis: { label: string; value: string; note: string; tone: Tone; href: string | null; trend: number[] }[]; tasks: { title: string; detail: string; action: string; href: string; tone: Tone }[] };
export type Stage = { id: number; name: string; kind: 'open' | 'won' | 'lost' };
export type Lead = { id: number; stage: number; kind: string; name: string; about: string; phone: string | null; heat: 'hot' | 'warm' | 'new'; score: number; why: string | null; at: string; waiting: boolean; late: boolean; value: number | null; remindAt: string | null; agent: string | null };
export type Leads = { stages: Stage[]; leads: Lead[]; numbers: { late: number; waiting: number; came: number; wait: number | null; won: number; value: number }; lateHours: number };
export type OneLead = { lead: Lead & { email: string | null; message: string | null; wants: string[]; reasons: string[]; agreed: string; remindOf: string | null; cleared: boolean; home: number | null }; stages: Stage[]; canEmail: boolean; talk: number | null; events: { id: number; kind: string; words: string | null; at: string; who: string | null }[] };
export type Answer = { id: number; state: 'found' | 'answered' | 'unknown' | 'refused'; text: string; ai: boolean; sources: { title: string; href: string }[]; points: string[]; items: { title: string; detail: string; action: string; href: string }[]; homes: { id: number; address: string; price: string; beds: number | null; baths: number | null; cars: number | null; photo: string | null }[]; steps: { kind: 'link' | 'book' | 'ask'; label: string; href?: string }[]; search: Record<string, unknown> };
export type Pin = { lng: number; lat: number; count: number; id: number; price: string };
export type SignInNow = { step: 'start' | 'email' | 'text' | 'password'; email?: string; sentTo?: string; second?: boolean; others?: ('email' | 'text' | 'password')[] };
export type Rewards = { sums: { key: string; label: string; money: number; total: number }[]; rewards: { id: number; title: string; about: string; left: number; back: number; status: string; label: string; why: string[]; reason: string | null; paidAt: string; readyOn: string | null; mayAsk: boolean; asked: boolean }[]; how: { name: string; words: string[] }[] };
export type Movement = { number: string; at: string; title: string; words: string; cents: number; left: number };
export type Wallet = { available: number; pending: number; check: number; paid: number; coming: { title: string; about: string; cents: number; on: string | null; isHeld: boolean }[]; rows: Movement[]; month: string; statements: { key: string; label: string; isOver: boolean }[] };
export type Statement = { label: string; isOver: boolean; open: number; close: number; sums: Record<string, number>; rows: Movement[] };
