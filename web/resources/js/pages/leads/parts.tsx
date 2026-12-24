import { useForm } from '@inertiajs/react';
import { Flame } from 'lucide-react';
import { formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';

export type Stage = { id: number; name: string; kind: 'open' | 'won' | 'lost' };
export type LeadCard = { id: number; stage: number; kind: 'home' | 'agent' | 'advert'; name: string; about: string; phone: string | null; heat: 'hot' | 'warm' | 'new'; score: number; why: string | null; at: string; waiting: boolean; late: boolean; value: number | null; remindAt: string | null; agent: string | null };
export const dollars = (value: number) => `$${formatNumber(value)}`;

/** Short words for a wait: "20 min", "5 hours", "3 days". */
export function ago(iso: string, now = Date.now()): string {
    const minutes = Math.max(0, Math.round((now - Date.parse(iso)) / 60000));
    if (minutes < 60) return `${minutes} min`;
    const hours = Math.round(minutes / 60);
    if (hours < 48) return `${hours} ${hours === 1 ? 'hour' : 'hours'}`;
    return `${Math.round(hours / 24)} days`;
}

export function Heat({ lead }: { lead: { heat: LeadCard['heat']; score: number } }) {
    if (lead.heat === 'new') return null;
    return <Badge tone={lead.heat === 'hot' ? 'bad' : 'warn'}>{lead.heat === 'hot' && <Flame size={15} aria-hidden />}{lead.heat === 'hot' ? 'Hot' : 'Warm'}</Badge>;
}

/** Won asks what it was worth, and lost asks why. Without the first, nobody can see what came back. */
export function EndDialog({ lead, stage, close }: { lead: { id: number; name: string; kind: LeadCard['kind']; value: number | null }; stage: Stage | null; close: () => void }) {
    return <Dialog title={stage ? `${lead.name}: ${stage.name}` : ''} open={stage !== null} onClose={close}>{stage && <EndForm lead={lead} stage={stage} close={close} />}</Dialog>;
}

const whys = ['Too expensive', 'Chose someone else', 'No answer', 'Not a real question', 'Changed their mind'];

function EndForm({ lead, stage, close }: { lead: { id: number; name: string; kind: LeadCard['kind']; value: number | null }; stage: Stage; close: () => void }) {
    const form = useForm({ stage: stage.id, value: lead.value ? String(lead.value) : '', why: '' });
    const send = (why?: string) => { form.transform((now) => ({ stage: now.stage, ...(stage.kind === 'won' ? { value: now.value.replace(/\D/g, '') || null } : { why: why ?? now.why }) })); form.put(`/leads/${lead.id}/stage`, { preserveScroll: true, onSuccess: close }); };
    if (stage.kind === 'lost') return <><p className="mb-3">Why? It helps you see a pattern later.</p><div className="grid gap-2.5">{whys.map((why) => <Button key={why} look="line" disabled={form.processing} onClick={() => send(why)}>{why}</Button>)}</div></>;
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); send(); }}><TextField label={lead.kind === 'advert' ? 'What is the job worth? ($)' : 'Final price ($)'} help="Only you see this. It shows what came back." inputMode="numeric" autoComplete="off" value={form.data.value ? formatNumber(Number(form.data.value.replace(/\D/g, ''))) : ''} onChange={(event) => form.setData('value', event.target.value.replace(/\D/g, '').slice(0, 9))} error={form.errors.value} /><Button type="submit" busy={form.processing} className="w-full">Save</Button></form>;
}
