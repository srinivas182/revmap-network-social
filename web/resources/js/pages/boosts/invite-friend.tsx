import { UserPlus } from '@/ui/icons';
import { useState } from 'react';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';

/** A member shows this one home to somebody. */
export function InviteFriend({ home, left }: { home: number; left: number }) {
    const [open, setOpen] = useState(false);
    const [email, setEmail] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [rest, setRest] = useState(left);
    const [sent, setSent] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const send = async () => { setBusy(true); setError(null); const answer = await sendForm<{ left: number }>(`/early/home/${home}/friends`, { email }, 'POST'); setBusy(false); if (answer.ok) { setRest(answer.answer.left); setSent(email); setEmail(''); } else setError(Object.values(answer.errors)[0] ?? 'It did not work. Please try again.'); };
    return (
        <>
            <Button look="line" onClick={() => { setSent(null); setError(null); setOpen(true); }}><UserPlus size={18} aria-hidden />Invite someone to this home</Button>
            <Dialog title="Show this home to someone" open={open} onClose={() => setOpen(false)}>
                <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); void send(); }}>
                    {sent && <p role="status" className="rounded-control bg-good-soft px-4 py-3">Sent to {sent}. You see under Early Access when they accept.</p>}
                    <TextField label="Their email" type="email" required value={email} onChange={(event) => setEmail(event.target.value)} error={error ?? undefined} help={`${rest} ${rest === 1 ? 'invitation' : 'invitations'} left today`} />
                    <ul className="list-disc space-y-1 pl-5 text-ink-soft"><li>They join free or sign in, and see only this home.</li><li>One person sees 3 homes at most as a guest, from all members together.</li><li>When several members invite the same person, the first invitation they accept counts.</li></ul>
                    <Button type="submit" busy={busy} disabled={rest === 0}>Send the invitation</Button>
                </form>
            </Dialog>
        </>
    );
}
