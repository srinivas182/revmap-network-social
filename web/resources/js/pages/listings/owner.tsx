import { X } from '@/ui/icons';
import { useEffect, useState } from 'react';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Card, Notice } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField, Toggle } from '@/ui/field';
import { TextArea } from '@/ui/text-area';
import { TextButton } from '@/ui/text-button';

type Now = { sellers: { id: number; name: string | null; email: string; isActive: boolean }[]; reads: boolean; note: string | null; canPay: boolean; paid: string | null; ready: boolean; asked: boolean };

/** The owner of this home: they follow it live, so the agent has less to report. */
export function Owner({ id, note }: { id: number; note?: string }) {
    const [now, setNow] = useState<Now | null>(null);
    const [open, setOpen] = useState<'invite' | 'note' | null>(null);
    const [typed, setTyped] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    useEffect(() => { const stop = new AbortController(); fetch(`/sellers/home/${id}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => { if (answer.ok) setNow((await answer.json()) as Now); }).catch(() => undefined); return () => stop.abort(); }, [id]);
    if (now === null) return null;
    const send = async (path: string, body: Record<string, unknown>, method: 'POST' | 'PUT' | 'DELETE' = 'POST') => {
        setBusy(true); setError(null);
        const sent = await sendForm<Now>(`/sellers/home/${id}${path}`, body, method);
        setBusy(false);
        if (sent.ok) { setNow(sent.answer); setOpen(null); } else setError(Object.values(sent.errors)[0] ?? null);
    };
    const show = (what: 'invite' | 'note') => { setTyped(what === 'note' ? (now.note ?? '') : ''); setError(null); setOpen(what); };
    const joined = now.sellers.some((one) => one.isActive);
    return (
        <Card title="The owner" note={note}>
            {now.sellers.length === 0 ? <p>Invite the owner. They see how many people look, ask and visit, and get a report each Monday. You do nothing for it.</p> : <ul>{now.sellers.map((one) => <li key={one.id} className="flex min-h-14 items-center gap-3 border-t border-line py-2 first:border-0"><span className="min-w-0 flex-1"><strong className="block font-semibold wrap-anywhere">{one.name ?? one.email}</strong><span className="text-sm text-ink-soft wrap-anywhere">{one.isActive ? one.email : 'Invited'}</span></span><button type="button" aria-label={`Take away ${one.name ?? one.email}`} disabled={busy} onClick={() => void send(`/people/${one.id}`, {}, 'DELETE')} className="grid size-11 place-items-center rounded-control text-ink-soft hover:bg-canvas"><X size={20} aria-hidden /></button></li>)}</ul>}
            {joined && <div className="mt-3 border-t border-line pt-3"><div className="flex min-h-11 items-center justify-between gap-3"><span className="font-medium">They may read new chats</span><Toggle on={now.reads} label="They may read new chats" onChange={(on) => void send('', { reads: on }, 'PUT')} /></div><p className="text-sm text-ink-soft">Buyers are told before they write. Phone and email stay with you.</p></div>}
            {joined && now.note && <p className="mt-3 rounded-control bg-canvas px-4 py-3">{now.note}</p>}
            {error && open === null && <div className="mt-3"><Notice tone="bad">{error}</Notice></div>}
            {now.asked && <div className="mt-3"><Notice>You asked the owner to pay for the package. The home goes live when they do. <TextButton onClick={() => void send('/pay', { on: false })}>Take it back</TextButton></Notice></div>}
            <div className="mt-4 grid gap-2.5">
                {now.canPay && !now.asked && <Button busy={busy} disabled={!now.ready} onClick={() => void send('/pay', { on: true })}>Seller Paid: ask the owner</Button>}
                {joined && <Button look="line" onClick={() => show('note')}>{now.note ? 'Change your words' : 'Write to the owner'}</Button>}
                <Button look={now.sellers.length === 0 ? 'action' : 'line'} onClick={() => show('invite')}>{now.sellers.length === 0 ? 'Invite the owner' : 'Invite another owner'}</Button>
            </div>
            {now.paid && <p className="mt-3 rounded-control bg-good-soft px-4 py-3 font-medium">The seller has paid for {now.paid}. There is nothing new to pay: put it on the site.</p>}
            {now.canPay && !now.asked && <p className="mt-2 text-sm text-ink-soft">{now.ready ? 'They choose the package and pay SRE, and the home goes live. It is theirs, also with another agent.' : 'Finish the listing first. Then the owner can pay for it.'}</p>}
            <Dialog title={open === 'note' ? 'Words for the owner' : 'Invite the owner'} open={open !== null} onClose={() => setOpen(null)}>
                <form className="grid grid-cols-1 gap-4" onSubmit={(event) => { event.preventDefault(); void (open === 'note' ? send('', { note: typed.trim() || null }, 'PUT') : send('/invite', { email: typed })); }}>
                    {open === 'note' ? <TextArea label="What happened, and what is next" rows={5} maxLength={1000} help="They see it at once, and in the report on Monday." value={typed} onChange={(event) => setTyped(event.target.value)} error={error ?? undefined} /> : <TextField label="Their email" type="email" value={typed} onChange={(event) => setTyped(event.target.value)} error={error ?? undefined} />}
                    <Button type="submit" busy={busy}>{open === 'note' ? 'Save' : 'Send the invitation'}</Button>
                </form>
            </Dialog>
        </Card>
    );
}
