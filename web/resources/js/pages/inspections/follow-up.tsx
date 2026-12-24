import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Phone, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { clockShortDay, clockTime } from '@/lib/clock';
import { postJson } from '@/lib/post-json';
import type { AiOffer } from '@/ui/ai-tools';
import { Button } from '@/ui/button';
import { Card, Empty, Notice, PageTitle } from '@/ui/card';
import { TextField } from '@/ui/field';
import { TextArea } from '@/ui/text-area';

type Person = { id: number; name: string; email: string | null; phone: string | null; agreed: boolean; lead: number | null };
type Group = { key: string; address: string; zone: string; start: string; subject: string; words: string; people: Person[] };

export default function FollowUp({ groups, ai }: { groups: Group[]; ai: AiOffer }) {
    const [left, setLeft] = useState(ai.left);
    const total = groups.reduce((sum, one) => sum + one.people.length, 0);
    return (
        <>
            <Head title="Thank your visitors" />
            <Link href="/inspections" className="mb-1 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Inspections</Link>
            <PageTitle title={total > 0 ? `${total} ${total === 1 ? 'visitor' : 'visitors'} to thank` : 'Everyone is thanked'}>The words are ready. Read them, change what you like, and send.</PageTitle>
            {groups.length === 0 ? <Card><Empty title="Nothing to send">After the next visit, the thank-you is ready here.</Empty></Card> : <div className="grid gap-4 lg:gap-5">{groups.map((one) => <One key={one.key} group={one} ai={ai} left={left} setLeft={setLeft} />)}</div>}
        </>
    );
}

function One({ group, ai, left, setLeft }: { group: Group; ai: AiOffer; left: number; setLeft: (left: number) => void }) {
    const mail = group.people.filter((one) => one.email !== null);
    const call = group.people.filter((one) => one.email === null);
    const form = useForm({ ids: mail.map((one) => one.id), subject: group.subject, words: group.words });
    const [busy, setBusy] = useState(false);
    const [note, setNote] = useState<string | null>(null);
    const cost = ai.costs['visit-note'] ?? 0;
    const turn = (id: number) => form.setData('ids', form.data.ids.includes(id) ? form.data.ids.filter((one) => one !== id) : [...form.data.ids, id]);
    const draft = async () => {
        const first = group.people[0];
        if (!first) return;
        setBusy(true);
        const answer = await postJson<{ text: string | null; left: number | null; problem: string | null }>('/inspections/follow-up/draft', { id: first.id });
        setBusy(false);
        if (answer?.left != null) setLeft(answer.left);
        if (answer?.text) form.setData('words', answer.text);
        setNote(answer?.text ? 'Written by AI. Read it and change anything that is not right.' : (answer?.problem ?? 'That did not work. Please try again.'));
    };
    return (
        <Card title={group.address} note={`${clockShortDay(group.start, group.zone)}, ${clockTime(group.start, group.zone)}`}>
            <div className="grid gap-5 lg:grid-cols-[1fr_1.4fr]">
                <div className="space-y-4">
                    {mail.length > 0 && <fieldset><legend className="mb-1 font-medium">Send to</legend><ul>{mail.map((one) => <li key={one.id}><label className="flex min-h-12 cursor-pointer items-center gap-3 border-t border-line py-1.5"><input type="checkbox" aria-label={one.name} checked={form.data.ids.includes(one.id)} onChange={() => turn(one.id)} className="size-5.5 accent-action" /><span className="min-w-0"><span className="block font-semibold">{one.name}</span><span className="block truncate text-ink-soft">{one.email}</span></span></label></li>)}</ul></fieldset>}
                    {call.length > 0 && <div><p className="mb-1 font-medium">No email</p><ul>{call.map((one) => <li key={one.id} className="flex min-h-13 items-center gap-2 border-t border-line py-1.5"><span className="min-w-0 flex-1"><span className="block font-semibold">{one.name}</span>{!one.agreed && <span className="block text-sm text-ink-soft">Did not say yes to contact</span>}</span>{one.phone && <a href={`tel:${one.phone.replace(/[^\d+]/g, '')}`} aria-label={`Call ${one.name}`} className="grid size-11 place-items-center rounded-control border border-line-strong text-action-dark hover:bg-canvas"><Phone size={18} aria-hidden /></a>}<Button look="line" className="w-20 px-3" aria-label={`Done with ${one.name}`} onClick={() => router.post('/inspections/follow-up/done', { ids: [one.id] }, { preserveScroll: true })}>Done</Button></li>)}</ul></div>}
                </div>
                {mail.length > 0 && <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/inspections/follow-up', { preserveScroll: true }); }}>
                    <TextField label="Subject" required maxLength={120} value={form.data.subject} onChange={(event) => form.setData('subject', event.target.value)} error={form.errors.subject} />
                    <TextArea label="Message" required rows={8} maxLength={3000} help="We add their first name, your name and a button for their answer." value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} />
                    {note && <Notice>{note}</Notice>}
                    <div className="grid gap-2.5 sm:grid-cols-2">{ai.on && <Button look="line" busy={busy} busyText="Writing" disabled={left < cost} onClick={draft}><Sparkles size={18} aria-hidden />Write it with AI ({cost})</Button>}<Button type="submit" busy={form.processing} busyText="Sending" disabled={form.data.ids.length === 0}>Send to {form.data.ids.length}</Button></div>
                </form>}
            </div>
        </Card>
    );
}
