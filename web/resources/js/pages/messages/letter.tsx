import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { formatNumber } from '@/lib/format';
import { postJson, sendForm } from '@/lib/post-json';
import { Button } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { ArrowLeft, Eye, Laptop, RotateCcw, Send, Smartphone, Sparkles, Trash2, Undo2 } from '@/ui/icons';
import { TextArea } from '@/ui/text-area';
import { Chips } from '../sharing/tabs';
import { Canvas } from './canvas';
import { asWords, filled, kinds, type Block, type Example, type Kind, type Part } from './parts';

type Letter = { key: string; name: string; when: string | null; isOwn: boolean; subject: string; blocks: Block[]; changed: boolean; canGoBack: boolean };
type Props = { letter: Letter; example: Example; marks: Record<string, string>; ai: boolean; canEmail: boolean; email: string; newsOn: boolean; roles: { value: string; label: string }[] };
const numbered = (blocks: Block[]): Part[] => blocks.map((one, at) => ({ ...one, id: at + 1 }));
const bare = (parts: Part[]): Block[] => parts.map((one) => ({ type: one.type, text: one.text, label: one.label, link: one.link, src: one.src, alt: one.alt }));

export default function EditLetter({ letter, example, marks, ai, canEmail, email, newsOn, roles }: Props) {
    const { url, props } = usePage();
    const errors = props.errors as Record<string, string>;
    const [subject, setSubject] = useState(letter.subject);
    const [name, setName] = useState(letter.name);
    const [parts, setParts] = useState(() => numbered(letter.blocks));
    const [chosen, setChosen] = useState<number | null>(null);
    const [before, setBefore] = useState<{ subject: string; parts: Part[] }[]>([]);
    const [seeing, setSeeing] = useState(false);
    const [asking, setAsking] = useState(false);
    const [sending, setSending] = useState(() => letter.isOwn && url.includes('send=1'));
    const [busy, setBusy] = useState(false);
    const saved = JSON.stringify([letter.name, letter.subject, bare(numbered(letter.blocks))]);
    const now = JSON.stringify([name, subject, bare(parts)]);
    const isNew = now !== saved;
    const keep = () => setBefore((all) => [...all.slice(-29), { subject, parts }]);
    const change = (next: Part[]) => { keep(); setParts(next); };
    const set = (id: number, more: Partial<Block>) => setParts((all) => all.map((one) => (one.id === id ? { ...one, ...more } : one)));
    const add = (kind: Kind, at: number) => { const id = Math.max(0, ...parts.map((one) => one.id)) + 1; change([...parts.slice(0, at), { ...kinds[kind].start, id }, ...parts.slice(at)]); setChosen(id); };
    const undo = () => { const last = before.at(-1); if (!last) return; setSubject(last.subject); setParts(last.parts); setBefore(before.slice(0, -1)); setChosen(null); };
    const what = { name, subject, blocks: bare(parts) };
    const base = `/admin/emails/${letter.key}`;
    const save = (then?: () => void) => router.put(base, what, { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => { setChosen(null); then?.(); } });
    // The usual words, or an older version, come from the server and take the place of what is on the screen.
    const fromServer = { preserveScroll: true, preserveState: false } as const;
    useEffect(() => {
        if (!isNew) return;
        const stay = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', stay);
        return () => window.removeEventListener('beforeunload', stay);
    }, [isNew]);
    const at = chosen === null ? parts.length : parts.findIndex((one) => one.id === chosen) + 1;
    return (
        <>
            <Head title={letter.name} />
            <Link href="/admin/emails" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />All emails</Link>
            <PageTitle title={letter.name} actions={<><Button look="line" className="sm:min-w-32" onClick={() => setSeeing(true)}><Eye size={18} aria-hidden />Preview</Button><Button className="sm:min-w-32" busy={busy} busyText="Saving" disabled={!isNew} onClick={() => save()}>{isNew || (!letter.isOwn && !letter.changed) ? 'Save' : 'Saved'}</Button></>}>{letter.isOwn ? 'Written by you. Press any part to change it.' : `Goes out by itself: ${letter.when?.charAt(0).toLowerCase()}${letter.when?.slice(1)}.`}</PageTitle>
            {errors.key && <div className="mb-4"><Notice tone="bad">{errors.key}</Notice></div>}
            {errors.blocks && <div className="mb-4"><Notice tone="bad">{errors.blocks}</Notice></div>}
            <div className="grid gap-4 xl:grid-cols-[1.75fr_1fr] xl:items-start xl:gap-5">
                <div className="min-w-0">
                    <Card className="mb-4">
                        <div className={letter.isOwn ? 'grid gap-4 sm:grid-cols-[1fr_2fr]' : ''}>{letter.isOwn && <TextField required label="Name" maxLength={80} value={name} onChange={(event) => setName(event.target.value)} error={errors.name} />}<TextField label="Subject" maxLength={160} value={subject} onFocus={keep} onChange={(event) => setSubject(event.target.value)} error={errors.subject} help={subject.includes('{') ? `People see: ${filled(subject, example)}` : `${subject.length} letters. A phone shows about 40.`} /></div>
                    </Card>
                    <div className="mb-4 xl:hidden"><Parts add={(kind) => add(kind, at)} row /></div>
                    <Canvas parts={parts} example={example} chosen={chosen} choose={(id) => { if (id !== null) keep(); setChosen(id); }} change={change} add={add} errors={errors} form={(part) => <Fields key={part.id} part={part} set={(more) => set(part.id, more)} marks={marks} usual={example.button} />} />
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5 xl:sticky xl:top-22">
                    <div className="hidden xl:block"><Card title="Add a part" note="drag it in, or press"><Parts add={(kind) => add(kind, at)} /></Card></div>
                    <Card title="Do more">
                        <div className="grid gap-2.5">
                            {letter.isOwn && <Button onClick={() => (isNew ? save(() => setSending(true)) : setSending(true))} className="w-full"><Send size={18} aria-hidden />Send to people</Button>}
                            <Button look="line" disabled={!canEmail} onClick={() => router.post('/admin/emails/test', { key: letter.key, subject, blocks: bare(parts) }, { preserveScroll: true, preserveState: true })} className="w-full"><Send size={18} aria-hidden />Send me a test</Button>
                            {letter.isOwn && <Button look="line" disabled={!ai} onClick={() => setAsking(true)} className="w-full"><Sparkles size={18} aria-hidden />Let AI write it</Button>}
                            <Button look="line" disabled={before.length === 0} onClick={undo} className="w-full"><Undo2 size={18} aria-hidden />Undo</Button>
                            {letter.canGoBack && <Button look="line" onClick={() => router.post(`${base}/back`, {}, fromServer)} className="w-full"><RotateCcw size={18} aria-hidden />Version before my last save</Button>}
                            {letter.changed && <Button look="line" onClick={() => window.confirm('Use the usual words again? Your words are removed.') && router.delete(base, fromServer)} className="w-full"><RotateCcw size={18} aria-hidden />Usual words again</Button>}
                            {letter.isOwn && <Button look="line" onClick={() => window.confirm(`Remove ${letter.name}?`) && router.delete(base)} className="w-full text-bad"><Trash2 size={18} aria-hidden />Remove this email</Button>}
                        </div>
                        <p className="mt-3 text-sm text-ink-soft">{canEmail ? `Tests go to ${email}.` : 'Email is not on yet. Set up Brevo in Integrations.'}{letter.isOwn && !ai && ' AI is not switched on yet.'}</p>
                    </Card>
                </div>
            </div>
            <Dialog title="How it looks" open={seeing} onClose={() => setSeeing(false)} wide><Seen letter={letter} subject={subject} blocks={bare(parts)} /></Dialog>
            <Dialog title="Let AI write it" open={asking} onClose={() => setAsking(false)}><Ask now={asWords(bare(parts))} take={(email) => { keep(); setSubject(email.subject); setParts(numbered(email.blocks)); setChosen(null); setAsking(false); }} /></Dialog>
            <Dialog title="Send to people" open={sending} onClose={() => setSending(false)}><SendTo base={base} roles={roles} newsOn={newsOn} done={() => setSending(false)} /></Dialog>
        </>
    );
}

function Parts({ add, row = false }: { add: (kind: Kind) => void; row?: boolean }) {
    return <ul className={row ? '-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none]' : 'grid grid-cols-2 gap-2.5'}>{(Object.keys(kinds) as Kind[]).filter((kind) => kind !== 'details').map((kind) => { const { label, icon: Icon } = kinds[kind]; return <li key={kind}><button type="button" draggable onDragStart={(event) => { event.dataTransfer.effectAllowed = 'copyMove'; event.dataTransfer.setData('part-kind', kind); }} onClick={() => add(kind)} className={`flex items-center gap-2.5 rounded-control border border-line-strong bg-surface font-medium transition hover:border-action hover:bg-action-soft ${row ? 'min-h-11 px-4 whitespace-nowrap' : 'min-h-14 w-full cursor-grab px-3.5'}`}><Icon size={20} aria-hidden className="text-action" />{label}</button></li>; })}</ul>;
}

function Fields({ part, set, marks, usual }: { part: Part; set: (more: Partial<Block>) => void; marks: Record<string, string>; usual: string | null }) {
    const area = useRef<HTMLDivElement>(null);
    const put = (sign: string) => {
        const box = area.current?.querySelector('textarea');
        const text = part.text ?? '';
        const [from, to] = [box?.selectionStart ?? text.length, box?.selectionEnd ?? text.length];
        set({ text: sign === '**' ? `${text.slice(0, from)}**${text.slice(from, to) || 'bold'}**${text.slice(to)}` : sign === '[]' ? `${text.slice(0, from)}[${text.slice(from, to) || 'words'}](https://)${text.slice(to)}` : `${text.slice(0, from)}${sign}${text.slice(to)}` });
        box?.focus();
    };
    const chip = 'inline-flex min-h-11 items-center rounded-pill border border-line-strong bg-surface px-3.5 text-sm font-medium hover:bg-canvas';
    if (part.type === 'line') return <p className="text-ink-soft">A thin line between two parts. Nothing to fill in.</p>;
    if (part.type === 'details') return usual === null ? <p className="text-ink-soft">The platform fills this in for each person. You can move it up or down.</p> : <TextField label="Words on the button" help="Empty: the usual words" maxLength={60} placeholder={usual} value={part.label ?? ''} onChange={(event) => set({ label: event.target.value })} />;
    if (part.type === 'picture') return <Picture part={part} set={set} />;
    if (part.type === 'button') return <div className="grid gap-4 sm:grid-cols-2"><TextField label="Words" maxLength={60} value={part.label ?? ''} onChange={(event) => set({ label: event.target.value })} /><TextField label="Leads to" help="/search, or https://..." maxLength={500} value={part.link ?? ''} onChange={(event) => set({ link: event.target.value })} /></div>;
    return (
        <div ref={area}>
            <TextArea label="Words" help={part.type === 'list' ? 'One on each line' : undefined} rows={part.type === 'heading' ? 2 : 5} maxLength={3000} value={part.text ?? ''} onChange={(event) => set({ text: event.target.value })} />
            <div className="mt-2.5 flex flex-wrap gap-2">{part.type !== 'heading' && <><button type="button" onClick={() => put('**')} className={`${chip} font-bold`}>Bold</button><button type="button" onClick={() => put('[]')} className={`${chip} underline`}>Link</button></>}{Object.entries(marks).map(([key, label]) => <button key={key} type="button" onClick={() => put(`{${key}}`)} className={chip}>+ {label}</button>)}</div>
        </div>
    );
}

function Picture({ part, set }: { part: Part; set: (more: Partial<Block>) => void }) {
    const [state, setState] = useState<'' | 'busy' | string>('');
    const send = async (file: File) => {
        setState('busy');
        const body = new FormData();
        body.append('picture', file);
        try {
            const answer = await fetch('/admin/emails/picture', { method: 'POST', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '') }, body });
            const read = (await answer.json()) as { src?: string; message?: string };
            if (answer.ok && read.src) { set({ src: read.src }); setState(''); } else setState(answer.status === 422 ? (read.message ?? 'Use another picture.') : 'That did not work. Please try again.');
        } catch { setState('That did not work. Please try again.'); }
    };
    return (
        <div className="grid gap-4">
            <label className="flex min-h-13 cursor-pointer items-center justify-center gap-2 rounded-control border-2 border-dashed border-line-strong px-4 font-semibold hover:bg-canvas">{state === 'busy' ? 'Uploading' : part.src ? 'Choose another picture' : 'Choose a picture'}<input type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" disabled={state === 'busy'} onChange={(event) => { const file = event.target.files?.[0]; if (file) void send(file); }} /></label>
            {state !== '' && state !== 'busy' && <p role="alert" className="text-sm font-medium text-bad">{state}</p>}
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="What it shows" help="For people who cannot see it" maxLength={160} value={part.alt ?? ''} onChange={(event) => set({ alt: event.target.value })} /><TextField label="Leads to" help="Empty: nothing happens" maxLength={500} value={part.link ?? ''} onChange={(event) => set({ link: event.target.value })} /></div>
        </div>
    );
}

/** The real email from the server, in the width of a computer or a phone. */
function Seen({ letter, subject, blocks }: { letter: Letter; subject: string; blocks: Block[] }) {
    const [size, setSize] = useState<'desk' | 'phone'>('desk');
    const [mail, setMail] = useState<{ subject: string; html: string } | string | null>(null);
    const what = JSON.stringify({ key: letter.key, subject, blocks });
    useEffect(() => {
        let gone = false;
        void sendForm<{ subject: string; html: string }>('/admin/emails/preview', JSON.parse(what) as Record<string, unknown>).then((sent) => { if (!gone) setMail(sent.ok ? sent.answer : (Object.values(sent.errors)[0] ?? 'That did not work.')); });
        return () => { gone = true; };
    }, [what]);
    if (typeof mail === 'string') return <Notice tone="bad">{mail}</Notice>;
    return (
        <>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3"><p className="min-w-0"><span className="text-sm text-ink-soft">Subject</span><strong className="block truncate">{mail?.subject ?? 'One moment'}</strong></p><div role="group" aria-label="Size" className="flex rounded-control bg-canvas p-1">{([['desk', 'Computer', Laptop], ['phone', 'Phone', Smartphone]] as const).map(([key, label, Icon]) => <button key={key} type="button" aria-pressed={size === key} onClick={() => setSize(key)} className={`flex min-h-10 items-center gap-2 rounded-lg px-4 font-medium ${size === key ? 'bg-surface text-action-dark shadow' : 'text-ink-soft'}`}><Icon size={18} aria-hidden />{label}</button>)}</div></div>
            <div className="grid place-items-center rounded-2xl bg-canvas p-2 sm:p-4"><iframe title="The email" sandbox="" srcDoc={mail?.html ?? ''} className={`h-[62dvh] rounded-xl border border-line bg-white transition-[width] ${size === 'phone' ? 'w-full max-w-[375px]' : 'w-full'}`} /></div>
        </>
    );
}

function Ask({ now, take }: { now: string; take: (email: { subject: string; blocks: Block[] }) => void }) {
    const [about, setAbout] = useState('');
    const [way, setWay] = useState<'new' | 'better'>('new');
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const ask = async () => {
        setBusy(true);
        const answer = await postJson<{ email: { subject: string; blocks: Block[] } | null; problem: string | null }>('/admin/emails/draft', { about, now: way === 'better' ? now : null });
        setBusy(false);
        if (answer?.email) take(answer.email); else setProblem(answer?.problem ?? 'That did not work. Please try again.');
    };
    return (
        <div className="grid gap-4">
            <Chips label="What to do" items={[{ key: 'new', label: 'Write a new one' }, { key: 'better', label: 'Improve this one' }]} value={way} onChange={setWay} />
            <TextArea label={way === 'new' ? 'What is it about?' : 'What must change?'} rows={5} maxLength={1000} placeholder={way === 'new' ? 'Agents can now see the whole week of open homes on their phone.' : 'Make it shorter, and start with the news.'} value={about} onChange={(event) => setAbout(event.target.value)} />
            {problem && <Notice tone="bad">{problem}</Notice>}
            <Button busy={busy} busyText="Writing" disabled={about.trim().length < 5} onClick={() => void ask()} className="w-full"><Sparkles size={18} aria-hidden />Write it</Button>
            <p className="text-sm text-ink-soft">You read and change it before anything is saved. Undo brings yours back.</p>
        </div>
    );
}

function SendTo({ base, roles, newsOn, done }: { base: string; roles: Props['roles']; newsOn: boolean; done: () => void }) {
    const [role, setRole] = useState('');
    const [sure, setSure] = useState(false);
    const [count, setCount] = useState<{ bell: number; email: number } | null>(null);
    const [busy, setBusy] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    const choose = (value: string) => { setRole(value); setCount(null); if (value) void fetch(`/admin/emails/people?role=${value}`, { headers: { Accept: 'application/json' } }).then((one) => (one.ok ? (one.json() as Promise<{ bell: number; email: number }>) : null)).then(setCount).catch(() => undefined); };
    if (!newsOn) return <Notice tone="warn">News by email is off. Open it under Modules, after the lawyer has read how members say yes.</Notice>;
    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); router.post(`${base}/send`, { role, sure }, { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: done }); }}>
            <SelectField label="Who gets it" required value={role} onChange={(event) => choose(event.target.value)} error={errors.role} options={[{ value: '', label: 'Choose' }, { value: 'everyone', label: 'Every member' }, ...roles.map((one) => ({ value: one.value, label: `Everyone with the role ${one.label}` }))]} />
            {count && <dl className="grid grid-cols-2 gap-2.5"><div className="rounded-2xl bg-canvas p-4"><dt className="text-sm text-ink-soft">Under the bell</dt><dd className="text-2xl font-bold">{formatNumber(count.bell)}</dd></div><div className="rounded-2xl bg-canvas p-4"><dt className="text-sm text-ink-soft">By email</dt><dd className="text-2xl font-bold">{formatNumber(count.email)}</dd></div></dl>}
            <p className="text-ink-soft">Only members who said yes to news get the email. That is the law in Australia. Each email ends with a link that stops them.</p>
            <label className="flex min-h-11 cursor-pointer items-center gap-3 font-medium"><input type="checkbox" className="size-5 accent-action" checked={sure} onChange={(event) => setSure(event.target.checked)} />I read the test, and it is right.</label>
            {errors.sure && <p role="alert" className="text-sm font-medium text-bad">{errors.sure}</p>}
            <Button type="submit" busy={busy} busyText="Sending" disabled={!role || !sure || count?.bell === 0} className="w-full">{count ? `Send to ${formatNumber(count.bell)} ${count.bell === 1 ? 'person' : 'people'}` : 'Send'}</Button>
        </form>
    );
}
