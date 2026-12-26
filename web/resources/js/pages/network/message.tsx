import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import type { Person } from '@/ui/face';
import { MessageCircle, Send } from '@/ui/icons';
import { TextArea } from '@/ui/text-area';

/** The chat sign beside a person. The first time it opens a small window with a friendly text; after that it opens the conversation. */
export function MessageButton({ person, thread, wide = false }: { person: Person; thread: number | null; wide?: boolean }) {
    const [open, setOpen] = useState(false);
    const first = person.name.split(' ')[0];
    const look = `inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line-strong bg-surface font-semibold text-action-dark transition hover:border-action hover:bg-action-soft ${wide ? 'w-full px-4' : 'size-11'}`;
    if (thread !== null) return <Link href={`/messages/${thread}`} aria-label={`Open your chat with ${first}`} title={`Open your chat with ${first}`} className={look}><MessageCircle size={19} aria-hidden />{wide && 'Open chat'}</Link>;
    return (
        <>
            <button type="button" onClick={() => setOpen(true)} aria-label={`Write to ${first}`} title={`Write to ${first}`} className={look}><MessageCircle size={19} aria-hidden />{wide && `Write to ${first}`}</button>
            <Dialog title={`Write to ${first}`} open={open} onClose={() => setOpen(false)}><Hello person={person} first={first ?? ''} /></Dialog>
        </>
    );
}

function Hello({ person, first }: { person: Person; first: string }) {
    const form = useForm({ words: `Hi ${first}, welcome to Social Real Estate. If you have a question, just ask me here.` });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/network/${person.id}/message`); }}>
            <TextArea label="Your message" rows={4} maxLength={600} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} />
            {form.errors.words && <p role="alert" className="font-medium text-bad">{form.errors.words}</p>}
            <p className="text-ink-soft">You can send one message now, and more when {first} answers. {first} can block messages at any time.</p>
            <Button type="submit" className="w-full" busy={form.processing} busyText="Sending"><Send size={18} aria-hidden />Send</Button>
        </form>
    );
}
