import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';

type Reply = { id: number; title: string; words: string; isShared: boolean; used: number; mayChange: boolean };
const blank: Reply = { id: 0, title: '', words: '', isShared: false, used: 0, mayChange: true };

export default function Replies({ replies, blanks, mayShare }: { replies: Reply[]; blanks: Record<string, string>; mayShare: boolean }) {
    const [open, setOpen] = useState<Reply | null>(null);
    return (
        <>
            <Head title="Saved replies" />
            <Link href="/messages" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Messages</Link>
            <PageTitle title="Saved replies" actions={<Button onClick={() => setOpen(blank)}><Plus size={19} aria-hidden />New reply</Button>}>Write it once. We fill in the name, the home and the next open time.</PageTitle>
            <Card>{replies.length === 0 ? <Empty title="No saved replies yet">Until you make your own, you have three to start with in each conversation.</Empty> : <ul>{replies.map((one) => <li key={one.id} className="flex items-center gap-4 border-t border-line py-3.5 first:border-0 first:pt-0 last:pb-0"><div className="min-w-0 flex-1"><p className="flex flex-wrap items-center gap-2 font-semibold">{one.title}{one.isShared && <Badge tone="info">Whole agency</Badge>}</p><p className="line-clamp-2 whitespace-pre-line text-ink-soft">{one.words}</p><p className="mt-0.5 text-sm text-ink-soft">Used {one.used} {one.used === 1 ? 'time' : 'times'}</p></div>{one.mayChange && <Button look="line" className="w-24 shrink-0" onClick={() => setOpen(one)}>Change</Button>}</li>)}</ul>}</Card>
            <Dialog title={open?.id ? 'Change this reply' : 'New reply'} open={open !== null} onClose={() => setOpen(null)}>{open && <Edit reply={open} blanks={blanks} mayShare={mayShare} done={() => setOpen(null)} />}</Dialog>
        </>
    );
}

function Edit({ reply, blanks, mayShare, done }: { reply: Reply; blanks: Record<string, string>; mayShare: boolean; done: () => void }) {
    const form = useForm({ title: reply.title, words: reply.words, shared: reply.isShared });
    const field = useRef<HTMLTextAreaElement>(null);
    const add = (key: string) => {
        const at = field.current?.selectionStart ?? form.data.words.length;
        form.setData('words', `${form.data.words.slice(0, at)}{${key}}${form.data.words.slice(field.current?.selectionEnd ?? at)}`);
        requestAnimationFrame(() => { field.current?.focus(); field.current?.setSelectionRange(at + key.length + 2, at + key.length + 2); });
    };
    const send = { preserveScroll: true, onSuccess: done };
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); if (reply.id) form.put(`/messages/replies/${reply.id}`, send); else form.post('/messages/replies', send); }}>
            <TextField label="Name" required maxLength={60} placeholder="Such as: Next open home" value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} error={form.errors.title} />
            <div><label htmlFor="reply-words" className="font-medium">Words</label><textarea ref={field} id="reply-words" required rows={6} maxLength={2000} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} className="mt-1.5 block w-full rounded-control border border-line-strong bg-surface px-3.5 py-3" />{form.errors.words && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{form.errors.words}</p>}</div>
            <div><p className="mb-2 text-ink-soft">Press to add something we fill in:</p><div className="flex flex-wrap gap-2">{Object.entries(blanks).map(([key, label]) => <Button key={key} look="line" className="rounded-pill px-4 font-medium" onClick={() => add(key)}>{label}</Button>)}</div></div>
            {mayShare && <label className="flex min-h-11 cursor-pointer items-center gap-3"><input type="checkbox" checked={form.data.shared} onChange={(event) => form.setData('shared', event.target.checked)} className="size-6 accent-action" />For everyone in the agency</label>}
            <div className={`grid gap-2.5 ${reply.id ? 'grid-cols-2' : ''}`}>{reply.id > 0 && <Button look="line" onClick={() => router.delete(`/messages/replies/${reply.id}`, send)}>Remove</Button>}<Button type="submit" busy={form.processing}>Save</Button></div>
        </form>
    );
}
