import { router, useForm } from '@inertiajs/react';
import { Flame, House, KeyRound, Search, TrendingUp, type LucideIcon } from '@/ui/icons';
import { formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';

export type Stage = { id: number; name: string; kind: 'open' | 'won' | 'lost' };
export type LeadCard = { id: number; link: string; type: string | null; stage: number; kind: 'home' | 'agent' | 'advert' | 'referral' | 'own'; name: string; about: string; phone: string | null; heat: 'hot' | 'warm' | 'new'; score: number; why: string | null; at: string; waiting: boolean; late: boolean; value: number | null; remindAt: string | null; agent: string | null };
export const types: [string, string, string, LucideIcon][] = [['buyer', 'Buyer', 'Looks for a home to buy', Search], ['seller', 'Seller', 'Wants to sell a home', House], ['tenant', 'Tenant', 'Looks for a home to rent', KeyRound], ['investor', 'Investor', 'Owns a home to let', TrendingUp]];

/** What they want, as four big buttons. */
export function TypePicker({ value, onChange, error }: { value: string; onChange: (type: string) => void; error?: string }) {
    return (
        <fieldset><legend className="mb-1.5 font-medium">What do they want?</legend><div className="grid grid-cols-2 gap-2">{types.map(([key, label, words, Icon]) => <label key={key} className="flex min-h-18 cursor-pointer items-center gap-2.5 rounded-control border border-line-strong px-3 py-2 has-checked:border-action has-checked:bg-action-soft has-focus-visible:outline-3 has-focus-visible:outline-action"><input type="radio" name="type" className="sr-only" checked={value === key} onChange={() => onChange(key)} /><Icon size={20} aria-hidden className="shrink-0 text-action" /><span className="leading-tight"><strong className="block">{label}</strong><span className="text-sm text-ink-soft">{words}</span></span></label>)}</div>{error && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{error}</p>}</fieldset>
    );
}

export const dollars = (value: number) => `$${formatNumber(value)}`;

/** Short words for a wait: "20 min", "5 hours", "3 days". */
export function ago(iso: string, now = Date.now()): string {
    const minutes = Math.max(0, Math.round((now - Date.parse(iso)) / 60000));
    if (minutes < 60) return `${minutes} min`;
    const hours = Math.round(minutes / 60);
    if (hours < 48) return `${hours} ${hours === 1 ? 'hour' : 'hours'}`;
    return `${Math.round(hours / 24)} days`;
}

/** The minutes on the server and in the browser can differ by one. That is fine, and no reason to draw the page again. */
export const Ago = ({ at }: { at: string }) => <span suppressHydrationWarning>{ago(at)}</span>;

export function Heat({ lead }: { lead: { heat: LeadCard['heat']; score: number } }) {
    if (lead.heat === 'new') return null;
    return <Badge tone={lead.heat === 'hot' ? 'bad' : 'warn'}>{lead.heat === 'hot' && <Flame size={15} aria-hidden />}{lead.heat === 'hot' ? 'Hot' : 'Warm'}</Badge>;
}

/** Won asks what it was worth, and lost asks why. Without the first, nobody can see what came back. */
export function EndDialog({ lead, stage, close }: { lead: { id: number; name: string; kind: LeadCard['kind']; value: number | null }; stage: Stage | null; close: () => void }) {
    return <Dialog title={stage ? `${lead.name}: ${stage.name}` : ''} open={stage !== null} onClose={close}>{stage && <EndForm lead={lead} stage={stage} close={close} />}</Dialog>;
}

/** A visit needs a day. "Not yet" moves the lead and leaves the day for later. */
/** A lead that is over goes back only after a question, because the sold numbers change with it. */
export function BackDialog({ lead, from, to, close }: { lead: { id: number; name: string } | null; from: Stage | null; to: Stage | null; close: () => void }) {
    const go = () => { if (lead && to) router.put(`/leads/${lead.id}/stage`, { stage: to.id }, { preserveScroll: true, preserveState: true, onSuccess: close }); };
    return <Dialog title={lead ? `Move ${lead.name} back?` : ''} open={to !== null} onClose={close}>{from && to && <><p>This lead is under <strong>{from.name}</strong>{from.kind === 'won' ? ', so it is counted as sold. Moving it back takes it out of your sold numbers.' : '.'} The history of the lead keeps both steps.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={close}>Leave it</Button><Button onClick={go}>Move to {to.name}</Button></div></>}</Dialog>;
}

export function DayDialog({ lead, stage, close }: { lead: { id: number; name: string } | null; stage: Stage | null; close: () => void }) {
    return <Dialog title={lead ? `When does ${lead.name.split(' ')[0]} come?` : ''} open={lead !== null && stage !== null} onClose={close}>{lead && stage && <DayForm key={lead.id} lead={lead} stage={stage} close={close} />}</Dialog>;
}

function DayForm({ lead, stage, close }: { lead: { id: number; name: string }; stage: Stage; close: () => void }) {
    const form = useForm({ stage: stage.id, day: '', time: '' });
    const errors = form.errors as Record<string, string>;
    const send = (at: string | null) => { form.transform((now) => ({ stage: now.stage, at })); form.put(`/leads/${lead.id}/stage`, { preserveScroll: true, onSuccess: close }); };
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); send(`${form.data.day}T${form.data.time}`); }}>
            <div className="grid grid-cols-2 gap-3"><TextField label="Day" type="date" required min={new Date().toISOString().slice(0, 10)} value={form.data.day} onChange={(event) => form.setData('day', event.target.value)} error={errors.at} /><TextField label="Time" type="time" required help="By the clock at the home" value={form.data.time} onChange={(event) => form.setData('time', event.target.value)} /></div>
            <p className="text-ink-soft">It shows under Inspections. They get an email, and we remind you two hours before.</p>
            <div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => send(null)}>No day yet</Button><Button type="submit" busy={form.processing} busyText="Saving">Save the day</Button></div>
        </form>
    );
}

export const needsDay = (stage: Stage) => stage.kind === 'open' && /inspection|visit/i.test(stage.name);

const whys = ['Too expensive', 'Chose someone else', 'No answer', 'Not a real question', 'Changed their mind'];

function EndForm({ lead, stage, close }: { lead: { id: number; name: string; kind: LeadCard['kind']; value: number | null }; stage: Stage; close: () => void }) {
    const form = useForm({ stage: stage.id, value: lead.value ? String(lead.value) : '', why: '' });
    const send = (why?: string) => { form.transform((now) => ({ stage: now.stage, ...(stage.kind === 'won' ? { value: now.value.replace(/\D/g, '') || null } : { why: why ?? now.why }) })); form.put(`/leads/${lead.id}/stage`, { preserveScroll: true, onSuccess: close }); };
    if (stage.kind === 'lost') return <><p className="mb-3">Why? It helps you see a pattern later.</p><div className="grid gap-2.5">{whys.map((why) => <Button key={why} look="line" disabled={form.processing} onClick={() => send(why)}>{why}</Button>)}</div></>;
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); send(); }}><TextField label={lead.kind === 'advert' ? 'What is the job worth? ($)' : 'Final price ($)'} help="Only you see this. It shows what came back." inputMode="numeric" autoComplete="off" value={form.data.value ? formatNumber(Number(form.data.value.replace(/\D/g, ''))) : ''} onChange={(event) => form.setData('value', event.target.value.replace(/\D/g, '').slice(0, 9))} error={form.errors.value} /><Button type="submit" busy={form.processing} className="w-full">Save</Button></form>;
}
