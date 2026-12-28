import { X } from '@/ui/icons';
import { useEffect, useState } from 'react';
import { clockShortDay, clockTime } from '@/lib/clock';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Card, Notice } from '@/ui/card';
import { SelectField, TextField } from '@/ui/field';

type State = { on: boolean; phase: { started: string; early: string; soon: string } | null; guests: { id: number; email: string; opened: boolean }[]; members: number };
const length = (from: string, to: string) => Math.round((new Date(to).getTime() - new Date(from).getTime()) / 86_400_000);
const choices = (days: number[], now: number) => [...new Set([...days, now])].sort((a, b) => a - b).map((one) => ({ value: String(one), label: one === 0 ? 'None' : one === 1 ? '1 day' : `${one} days` }));

/** On the page of a listing in Early Access: when it opens, and who may look before. */
export function EarlyCard({ home, zone }: { home: number; zone: string }) {
    const [state, setState] = useState<State | null>(null);
    const [email, setEmail] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    useEffect(() => { const stop = new AbortController(); fetch(`/early/home/${home}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then((one) => (one.ok ? one.json() : null)).then((one: State | null) => one && setState(one)).catch(() => undefined); return () => stop.abort(); }, [home]);
    if (!state?.phase) return null;
    const { phase, guests, members, on } = state;
    const send = async (path: string, body: Record<string, unknown>, method: 'POST' | 'PUT' | 'DELETE') => { setBusy(true); const answer = await sendForm<State>(`/early/home/${home}${path}`, body, method); setBusy(false); if (answer.ok) { setState(answer.answer); setErrors({}); if (path === '/guests') setEmail(''); } else setErrors(answer.errors); };
    const [days, soon] = [length(phase.started, phase.early), length(phase.early, phase.soon)];
    return (
        <Card title="Early Access">
            <p>Everyone sees {soon > 0 ? 'Coming soon' : 'the home'} from <strong className="font-semibold">{clockShortDay(phase.early, zone)}, {clockTime(phase.early, zone)}</strong>{soon > 0 && <>, and it is live from <strong className="font-semibold">{clockShortDay(phase.soon, zone)}</strong></>}. {on ? `${members} ${members === 1 ? 'member' : 'members'} can see it now.` : ''}</p>
            <div className="mt-4 grid grid-cols-2 gap-3"><SelectField label="Early Access VIP, days" options={choices([3, 5, 7, 10, 14], days)} value={String(days)} disabled={busy} onChange={(event) => void send('', { days: Number(event.target.value), soon }, 'PUT')} error={errors.days} /><SelectField label="Coming soon, days" options={choices([0, 2, 3, 5, 7], soon)} value={String(soon)} disabled={busy} onChange={(event) => void send('', { days, soon: Number(event.target.value) }, 'PUT')} /></div>
            {on && <form className="mt-4 grid gap-3" onSubmit={(event) => { event.preventDefault(); void send('/guests', { email }, 'POST'); }}><TextField label="Invite someone" type="email" required placeholder="name@example.com" value={email} onChange={(event) => setEmail(event.target.value)} error={errors.email} /><Button type="submit" look="line" busy={busy}>Send the invitation</Button></form>}
            {errors.form && <div className="mt-3"><Notice tone="bad">{errors.form}</Notice></div>}
            {guests.length > 0 && <ul className="mt-3">{guests.map((one) => <li key={one.id} className="flex items-center gap-3 border-t border-line py-1.5"><span className="min-w-0 flex-1 truncate">{one.email}<span className="block text-sm text-ink-soft">{one.opened ? 'Looked at it' : 'Not opened yet'}</span></span><button type="button" aria-label={`Take away ${one.email}`} onClick={() => void send(`/guests/${one.id}`, {}, 'DELETE')} className="grid size-11 place-items-center rounded-control hover:bg-canvas"><X size={18} aria-hidden /></button></li>)}</ul>}
        </Card>
    );
}
