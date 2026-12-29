import { useForm } from '@inertiajs/react';
import { useEffect, useId, useState } from 'react';
import { formatBytes } from '@/lib/format';
import { Button } from '@/ui/button';
import { TextField } from '@/ui/field';
import { fileProblem } from '@/ui/file-field';
import { Paperclip, Send, X } from '@/ui/icons';
import { PlaceBox } from '@/ui/place-box';
import { TextArea } from '@/ui/text-area';

export type Person = { id: number; name: string; label: string; more?: string };
export type Paper = { id: number; name: string; size: number; isPicture: boolean; link: string };
export type Start = { id?: number; answers?: number | null; to: Person[]; cc: Person[]; bcc: Person[]; subject: string; body: string; files: Paper[] };
type Part = 'to' | 'cc' | 'bcc';

/** Like an email, but the people are chosen by name and role. */
export function Compose({ start, done }: { start: Start; done: () => void }) {
    const id = useId();
    const [people, setPeople] = useState({ to: start.to, cc: start.cc, bcc: start.bcc });
    const [hasCopy, setCopy] = useState(start.cc.length > 0 || start.bcc.length > 0);
    const [kept, setKept] = useState(start.files);
    const form = useForm({ subject: start.subject, body: start.body, files: [] as File[] });
    const errors = form.errors as Record<string, string | undefined>;
    const wrong = errors.to ?? errors.cc ?? errors.bcc;
    const [isShown, setShown] = useState(true);
    const change = (part: Part, all: Person[]) => { setShown(false); setPeople({ ...people, [part]: all }); };
    const send = (isSent: boolean) => {
        setShown(true);
        form.transform((now) => ({ ...now, id: start.id ?? null, answers: start.answers ?? null, send: isSent, to: people.to.map((one) => one.id), cc: people.cc.map((one) => one.id), bcc: people.bcc.map((one) => one.id), keep: kept.map((one) => one.id) }) as never);
        form.post('/mail', { forceFormData: true, preserveScroll: true, onSuccess: done });
    };
    const papers = kept.length + form.data.files.length;
    const [notTaken, setNotTaken] = useState<string>();
    const fileWrong = notTaken ?? errors.files ?? Object.entries(errors).find(([key]) => key.startsWith('files.'))?.[1];
    return (
        <form noValidate className="grid gap-4" onSubmit={(event) => { event.preventDefault(); send(true); }}>
            <Names label="To" must people={people.to} set={(all) => change('to', all)} error={isShown ? wrong : undefined} />
            {hasCopy ? <><Names label="CC, everyone sees them" people={people.cc} set={(all) => change('cc', all)} /><Names label="BCC, only you see them" people={people.bcc} set={(all) => change('bcc', all)} /></> : <button type="button" onClick={() => setCopy(true)} className="min-h-11 justify-self-start font-medium text-action-dark hover:underline">Add CC or BCC</button>}
            <TextField label="Subject" required maxLength={150} value={form.data.subject} onChange={(event) => form.setData('subject', event.target.value)} error={errors.subject} />
            <TextArea label="Message" required rows={9} maxLength={20000} value={form.data.body} onChange={(event) => form.setData('body', event.target.value)} error={errors.body} />
            <div>
                {papers > 0 && <ul className="mb-2 grid gap-2 *:min-w-0">{[...kept.map((one) => ({ key: `k${one.id}`, name: one.name, size: one.size, drop: () => setKept(kept.filter((two) => two.id !== one.id)) })), ...form.data.files.map((one, at) => ({ key: `n${at}${one.name}`, name: one.name, size: one.size, drop: () => form.setData('files', form.data.files.filter((_, index) => index !== at)) }))].map((one) => <li key={one.key} className="flex items-center gap-2 rounded-control border border-line pl-3"><FileSign name={one.name} /><span className="min-w-0 flex-1 truncate" title={one.name}>{shortName(one.name)}</span><span className="text-sm text-ink-soft">{formatBytes(one.size)}</span><button type="button" onClick={one.drop} aria-label={`Take off ${one.name}`} className="grid size-11 place-items-center text-ink-soft"><X size={17} aria-hidden /></button></li>)}</ul>}
                {papers < 5 && <label htmlFor={id} className="inline-flex min-h-11 cursor-pointer items-center gap-2 font-medium text-action-dark hover:underline has-focus-visible:outline-3 has-focus-visible:outline-action"><Paperclip size={18} aria-hidden />Add a file<input id={id} type="file" multiple accept=".pdf,image/*" className="sr-only" onChange={(event) => { const all = Array.from(event.target.files ?? []); setNotTaken(all.map((one) => fileProblem(one, '.pdf,image/*', 10)).find(Boolean)); form.setData('files', [...form.data.files, ...all.filter((one) => !fileProblem(one, '.pdf,image/*', 10))].slice(0, 5 - kept.length)); event.target.value = ''; }} /></label>}
                <p className="text-sm text-ink-soft">PDF or photo, 10 MB each, 5 at most.</p>
                {fileWrong && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{fileWrong}</p>}
            </div>
            <div className="grid grid-cols-2 gap-2.5"><Button look="line" disabled={form.processing} onClick={() => send(false)}>Keep as draft</Button><Button type="submit" busy={form.processing} busyText="Sending"><Send size={18} aria-hidden />Send</Button></div>
            <p className="text-sm text-ink-soft">SRE Mail stays inside SRE. Nobody sees your email address or phone number.</p>
        </form>
    );
}

/** A long name keeps its start and its end, so the kind of file is always in sight. */
export const shortName = (name: string) => (name.length <= 42 ? name : `${name.slice(0, 26)}…${name.slice(-12)}`);
export const FileSign = ({ name }: { name: string }) => { const isPdf = /\.pdf$/i.test(name); return <span aria-hidden className={`grid h-7 w-11 shrink-0 place-items-center rounded text-xs font-bold text-white ${isPdf ? 'bg-[#c4283a]' : 'bg-[#0277a8]'}`}>{isPdf ? 'PDF' : 'PHOTO'}</span>; };

function Names({ label, must, people, set, error }: { label: string; must?: boolean; people: Person[]; set: (people: Person[]) => void; error?: string }) {
    const [find, setFind] = useState('');
    return (
        <div>
            <PlaceBox<Person> label={must ? `${label} *` : label} placeholder="Type a name or an agency" none="Nobody found. Try the first name." value={find} onChange={setFind} address="/mail/people" words={(one) => `${one.name}, ${one.label}${one.more ? `, ${one.more}` : ''}`} onPick={(one) => { setFind(''); if (!people.some((two) => two.id === one.id)) set([...people, one]); }} />
            {people.length > 0 && <ul className="mt-2 flex flex-wrap gap-2">{people.map((one) => <li key={one.id}><button type="button" aria-label={`Take off ${one.name}`} title={[one.label, one.more].filter(Boolean).join(', ')} onClick={() => set(people.filter((two) => two.id !== one.id))} className="flex min-h-11 items-center gap-2 rounded-pill bg-action-soft px-3.5 font-medium text-action-dark">{one.name}<X size={15} aria-hidden /></button></li>)}</ul>}
            {error && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{error}</p>}
        </div>
    );
}

/** The person behind an Email button on another page. */
export function usePerson(id: number | null): Person | null {
    const [person, setPerson] = useState<Person | null>(null);
    useEffect(() => {
        if (id === null) return;
        const stop = new AbortController();
        fetch(`/mail/people/${id}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => { if (answer.ok) setPerson((await answer.json()) as Person); }).catch(() => undefined);
        return () => stop.abort();
    }, [id]);
    return person;
}
