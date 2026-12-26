import { router } from '@inertiajs/react';
import { useState } from 'react';
import { formatDate, formatDay, formatNumber } from '@/lib/format';
import { sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Badge } from '@/ui/card';
import { ListUl, Mail, MessageSquareText, Pencil, Phone, Trash2, WhatsApp, type LucideIcon } from '@/ui/icons';
import { TextArea } from '@/ui/text-area';
import { TextButton } from '@/ui/text-button';
import { whatsApp, type Choices, type Whole } from './parts';

/** Everything about one person, with the ways to reach them first. */
export function ContactWhole({ one, choices, change, put, close, tasks }: { one: Whole; choices: Choices; change: () => void; put: (one: Whole) => void; close: () => void; tasks: boolean }) {
    const [words, setWords] = useState('');
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | undefined>();
    const [sure, setSure] = useState(false);
    const ways: [string, string, LucideIcon][] = [...(one.phone ? [['Call', `tel:${one.phone}`, Phone], ['Text', `sms:${one.phone}`, MessageSquareText], ['WhatsApp', whatsApp(one.phone), WhatsApp]] as [string, string, LucideIcon][] : []), ...(one.email ? [['Email', `mailto:${one.email}`, Mail]] as [string, string, LucideIcon][] : [])];
    const wish = one.wish && [one.wish.suburbs?.join(', '), one.wish.beds ? `${one.wish.beds} beds or more` : null, one.wish.most ? `up to $${formatNumber(one.wish.most)}` : null].filter(Boolean).join(', ');
    const facts = ([['Email', one.email], ['Mobile', one.phone], ['Address', [one.address, one.suburb].filter(Boolean).join(', ')], ['Company', one.company], ['Agent', one.agent], ['Birthday', one.birthday], ['Bought a home', one.boughtOn && formatDate(one.boughtOn)], ['Sold a home', one.soldOn && formatDate(one.soldOn)], ['Appraisal', one.appraisedOn && formatDate(one.appraisedOn)], ['Lease from', one.leaseFrom && formatDate(one.leaseFrom)], ['Lease until', one.leaseUntil && formatDate(one.leaseUntil)], ['Looks for', wish], ['Sells with us', one.listingId && choices.homes[one.listingId]]] as [string, string | null | undefined | 0][]).filter(([, value]) => value);
    const note = async () => {
        setBusy(true); setProblem(undefined);
        const sent = await sendForm<Whole>(`/contacts/${one.id}/notes`, { words });
        setBusy(false);
        if (sent.ok) { setWords(''); put(sent.answer); } else setProblem(Object.values(sent.errors)[0]);
    };
    return (
        <div className="space-y-5">
            <div className="flex flex-wrap gap-2"><Badge tone={one.agree === 'no' ? 'bad' : one.agree === 'ask' ? 'warn' : 'good'}>{choices.agree[one.agree]}</Badge>{one.tags.map((tag) => <Badge key={tag} tone="info">{tag}</Badge>)}</div>
            <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-4">{ways.map(([label, href, Icon]) => <a key={label} href={href} {...(href.startsWith('https') ? { target: '_blank', rel: 'noopener' } : {})} className="flex min-h-12 items-center justify-center gap-2 rounded-control border border-line-strong font-medium hover:bg-canvas"><Icon size={19} aria-hidden className="text-action-dark" />{label}</a>)}</div>
            <dl className="grid gap-x-6 sm:grid-cols-2">{facts.map(([label, value]) => <div key={label} className="flex justify-between gap-4 border-t border-line py-2.5"><dt className="shrink-0 text-ink-soft">{label}</dt><dd className="min-w-0 text-right font-medium wrap-anywhere">{value}</dd></div>)}</dl>
            <section><TextArea label="Notes" rows={2} maxLength={2000} placeholder="Prefers a call after 5 pm" value={words} onChange={(event) => setWords(event.target.value)} error={problem} />
                {words.trim() !== '' && <Button className="mt-2 w-full sm:w-auto" busy={busy} busyText="Saving" onClick={() => void note()}>Save note</Button>}
                <ul className="mt-3">{one.notes.map((item) => <li key={item.id} className="border-t border-line py-2.5"><p className="whitespace-pre-line wrap-anywhere">{item.words}</p><p className="text-sm text-ink-soft">{[item.by, formatDay(item.at.slice(0, 10))].filter(Boolean).join(', ')}</p></li>)}</ul>
            </section>
            {one.until && <p className="text-sm text-ink-soft">This person came from a lead. The contact goes by itself on {formatDate(one.until.slice(0, 10))}, unless you write a note.</p>}
            <div className="grid gap-2.5 sm:grid-cols-2"><Button onClick={change}><Pencil size={18} aria-hidden />Change</Button>{tasks && <Button look="line" onClick={() => router.get('/tasks', { new: 1, title: `Call ${one.name}`, about: one.phone ?? one.email ?? '' })}><ListUl size={18} aria-hidden />Make a task</Button>}</div>
            {sure ? <div className="flex flex-wrap items-center gap-3 rounded-2xl bg-bad-soft p-4"><p className="min-w-0 flex-1 font-medium">Remove {one.name} and all notes?</p><Button look="danger" onClick={() => router.delete(`/contacts/${one.id}`, { onSuccess: close })}>Remove</Button><Button look="line" onClick={() => setSure(false)}>Keep</Button></div> : <TextButton onClick={() => setSure(true)}><Trash2 size={17} aria-hidden />Remove this contact</TextButton>}
        </div>
    );
}
