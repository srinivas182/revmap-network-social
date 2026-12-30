import { useCallback, useEffect, useState } from 'react';
import { formatBytes } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, Toggle } from '@/ui/field';
import { FileField } from '@/ui/file-field';
import { FileText, Plus, Trash2 } from '@/ui/icons';

type Paper = { id: number; kind: string; label: string; name: string; size: number; public: boolean; sent: boolean };
type Now = { kinds: Record<string, string>; most: number; papers: Paper[]; asks: number; left: number };
const token = () => decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');

/** The documents of a home, for whoever sells it. Each one is private, open to everyone, or sent to people who ask. */
export function HomePapers({ home, locked = false }: { home: number; locked?: boolean }) {
    const [now, setNow] = useState<Now | null>(null);
    const [adding, setAdding] = useState(false);
    const [going, setGoing] = useState<Paper | null>(null);
    const [wrong, setWrong] = useState<string | null>(null);
    useEffect(() => { const stop = new AbortController(); fetch(`/listings/${home}/papers`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => { if (answer.ok) setNow(await answer.json()); }).catch(() => undefined); return () => stop.abort(); }, [home]);
    const send = useCallback(async (address: string, method: string, body: BodyInit | null, json = true): Promise<Record<string, string> | null> => {
        const answer = await fetch(address, { method, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token(), ...(json && { 'Content-Type': 'application/json' }) }, body }).catch(() => null);
        if (answer?.ok) { setNow(await answer.json()); return null; }
        if (answer?.status === 422) return Object.fromEntries(Object.entries(((await answer.json()) as { errors: Record<string, string[]> }).errors).map(([key, words]) => [key, words[0] ?? '']));
        return { form: answer ? 'That did not work. Please try again.' : 'You seem to be offline. Please try again.' };
    }, []);
    if (now === null || (locked && now.papers.length === 0)) return null;
    const change = async (one: Paper, what: Partial<Record<'public' | 'sent', boolean>>) => setWrong(Object.values((await send(`/papers/${one.id}`, 'PUT', JSON.stringify(what))) ?? {})[0] ?? null);
    return (
        <Card title="Documents" note={now.papers.length > 0 ? `${now.papers.length} of ${now.most}` : undefined}>
            <p className="text-ink-soft">The contract, reports and other papers. {locked ? 'The home is sold, so they stay as they are.' : 'You choose for each one who gets it.'}</p>
            {now.papers.length > 0 && <ul className="mt-3">{now.papers.map((one) => (
                <li key={one.id} className="border-t border-line py-3.5 first:border-0">
                    <div className="flex items-center gap-3"><FileText size={24} aria-hidden className="shrink-0 text-action" /><span className="min-w-0 flex-1"><strong className="block font-semibold">{one.label}</strong><a href={`/papers/${one.id}/file`} className="block truncate text-action-dark hover:underline">{one.name}</a><span className="text-sm text-ink-soft">{formatBytes(one.size)}</span></span><button type="button" aria-label={`Remove ${one.name}`} onClick={() => setGoing(one)} className="grid size-11 shrink-0 place-items-center rounded-control text-ink-soft hover:bg-canvas"><Trash2 size={18} aria-hidden /></button></div>
                    {!locked && <div className="mt-2 grid gap-1.5 rounded-control bg-canvas px-3.5 py-2">
                        <div className="flex min-h-11 items-center justify-between gap-3"><span><span className="block font-medium">Everyone can open it</span><span className="text-sm text-ink-soft">On the page of the home</span></span><Toggle on={one.public} label={`Everyone can open ${one.name}`} onChange={(on) => void change(one, { public: on })} /></div>
                        <div className="flex min-h-11 items-center justify-between gap-3"><span><span className="block font-medium">Send it to people who ask</span><span className="text-sm text-ink-soft">It goes to their Saved section, and you get their name</span></span><Toggle on={one.sent} label={`Send ${one.name} to people who ask`} onChange={(on) => void change(one, { sent: on })} /></div>
                        {!one.public && !one.sent && <p className="pb-1 text-sm font-medium">Private. Only you and your team see it.</p>}
                    </div>}
                </li>))}</ul>}
            {wrong && <p role="alert" className="mt-2 font-medium text-bad">{wrong}</p>}
            {(now.asks > 0 || now.left > 0) && <p className="mt-3 border-t border-line pt-3">{now.asks} {now.asks === 1 ? 'person has' : 'people have'} the documents.{now.left > 0 && ` ${now.left} deleted the folder and ${now.left === 1 ? 'is' : 'are'} not interested any more.`}</p>}
            {!locked && now.papers.length < now.most && <Button look={now.papers.length === 0 ? 'action' : 'line'} className="mt-4 w-full" onClick={() => setAdding(true)}><Plus size={18} aria-hidden />Add a document</Button>}
            <Dialog title="Add a document" open={adding} onClose={() => setAdding(false)}>{adding && <Add home={home} kinds={now.kinds} send={send} done={() => setAdding(false)} />}</Dialog>
            <Dialog title="Remove this document?" open={going !== null} onClose={() => setGoing(null)}><p><strong className="font-semibold">{going?.name}</strong> goes from the page of the home. People who have a copy in their folder keep it.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setGoing(null)}>Keep it</Button><Button look="danger" onClick={() => { const one = going; setGoing(null); if (one) void send(`/papers/${one.id}`, 'DELETE', null).then((errors) => setWrong(Object.values(errors ?? {})[0] ?? null)); }}>Remove</Button></div></Dialog>
        </Card>
    );
}

function Add({ home, kinds, send, done }: { home: number; kinds: Record<string, string>; send: (address: string, method: string, body: BodyInit | null, json?: boolean) => Promise<Record<string, string> | null>; done: () => void }) {
    const [kind, setKind] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [who, setWho] = useState({ public: false, sent: false });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const add = async () => {
        const body = new FormData();
        body.set('kind', kind); body.set('public', who.public ? '1' : '0'); body.set('sent', who.sent ? '1' : '0');
        if (file) body.set('file', file);
        setBusy(true);
        const said = await send(`/listings/${home}/papers`, 'POST', body, false);
        setBusy(false);
        if (said === null) done(); else setErrors(said);
    };
    return (
        <form noValidate className="grid gap-4" onSubmit={(event) => { event.preventDefault(); void add(); }}>
            <SelectField label="What is it?" required options={[{ value: '', label: 'Choose' }, ...Object.entries(kinds).map(([value, label]) => ({ value, label }))]} value={kind} onChange={(event) => { setKind(event.target.value); setErrors({ ...errors, kind: '' }); }} error={errors.kind || undefined} />
            <FileField label="The file" required help="PDF or photo, up to 15 MB" file={file} onChange={(one) => { setFile(one); setErrors({ ...errors, file: '' }); }} error={errors.file || undefined} />
            <fieldset className="grid gap-2"><legend className="mb-1.5 font-medium">Who gets it?</legend>{([['public', 'Everyone can open it', 'On the page of the home'], ['sent', 'Send it to people who ask', 'It goes to their Saved section, and you get their name']] as const).map(([key, label, help]) => <label key={key} aria-label={label} className="flex min-h-13 cursor-pointer items-start gap-3 rounded-control border border-line px-3.5 py-2.5 has-checked:border-action has-checked:bg-action-soft"><input type="checkbox" checked={who[key]} onChange={(event) => setWho({ ...who, [key]: event.target.checked })} className="mt-0.5 size-6 accent-action" /><span><strong className="block font-semibold">{label}</strong><span className="text-sm text-ink-soft">{help}</span></span></label>)}<p className="text-sm text-ink-soft">Choose none, and only you and your team see it.</p></fieldset>
            {errors.form && <p role="alert" className="font-medium text-bad">{errors.form}</p>}
            <Button type="submit" busy={busy} busyText="Sending" className="min-h-13 w-full">Add it</Button>
        </form>
    );
}
