import { Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/ui/button';
import { Badge } from '@/ui/card';
import { Toggle } from '@/ui/field';
import { ArrowLeft, ChevronRight, Search, Send } from '@/ui/icons';
import { TextArea } from '@/ui/text-area';

export type RoleName = { key: string; label: string };
type Member = { id: number; name: string; label: string; photo: string | null; thread: number | null };
const get = <Answer,>(address: string, signal: AbortSignal) => fetch(address, { headers: { Accept: 'application/json' }, signal }).then((answer) => (answer.ok ? (answer.json() as Promise<Answer>) : null)).catch(() => null);

/** First the role, then the person, then one message. */
export function NewMessage({ roles, to, isOpen, done }: { roles: RoleName[]; to: number | null; isOpen: boolean; done: () => void }) {
    const [role, setRole] = useState<string | null>(null);
    const [find, setFind] = useState('');
    const [people, setPeople] = useState<Member[] | null>(null);
    const [person, setPerson] = useState<Member | null>(null);
    useEffect(() => {
        if (to === null) return;
        const stop = new AbortController();
        void get<Member>(`/messages/people/${to}`, stop.signal).then((one) => { if (one?.thread) router.visit(`/messages/${one.thread}`); else if (one) setPerson(one); });
        return () => stop.abort();
    }, [to]);
    useEffect(() => {
        if (role === null) return;
        const stop = new AbortController();
        const timer = setTimeout(() => void get<Member[]>(`/messages/people?role=${role}&q=${encodeURIComponent(find.trim())}`, stop.signal).then((found) => { if (!stop.signal.aborted) setPeople(found ?? []); }), 200);
        return () => { clearTimeout(timer); stop.abort(); };
    }, [role, find]);
    if (person) return <Words person={person} back={() => setPerson(null)} done={done} />;
    return (
        <div>
            <fieldset><legend className="mb-2 font-medium">Who do you want to write to?</legend><div className="flex flex-wrap gap-2">{roles.map((one) => <label key={one.key} className="flex min-h-11 cursor-pointer items-center rounded-pill border border-line-strong px-4 font-medium has-checked:border-action has-checked:bg-action has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action"><input type="radio" name="role" className="sr-only" checked={role === one.key} onChange={() => { setRole(one.key); setPeople(null); }} />{one.label}</label>)}</div></fieldset>
            {role && <div className="mt-4"><div className="flex items-center gap-2 rounded-control border border-line-strong px-3"><Search size={18} aria-hidden className="text-ink-soft" /><input type="search" aria-label="Find a person" placeholder="First name, agency or member code" value={find} onChange={(event) => setFind(event.target.value)} className="min-h-12 min-w-0 flex-1 bg-transparent outline-none" /></div>
                {people === null ? <p role="status" className="py-6 text-center text-ink-soft">One moment…</p> : people.length === 0 ? <p className="py-6 text-center text-ink-soft">Nobody found.</p> : <ul className="mt-2 max-h-80 overflow-y-auto">{people.map((one) => { const look = 'flex min-h-14 w-full items-center gap-3 border-b border-line px-1 py-2 text-left hover:bg-canvas'; const inside = <><span aria-hidden className="grid size-10 shrink-0 place-items-center overflow-hidden rounded-pill bg-action-soft font-semibold text-action-dark">{one.photo ? <img src={one.photo} alt="" className="size-full object-cover" /> : one.name.slice(0, 1).toUpperCase()}</span><span className="min-w-0 flex-1"><strong className="block truncate font-semibold">{one.name}</strong><span className="text-sm text-ink-soft">{one.label}</span></span>{one.thread ? <Badge tone="info">Open chat</Badge> : <ChevronRight size={18} aria-hidden className="text-ink-soft" />}</>; return <li key={one.id}>{one.thread ? <Link href={`/messages/${one.thread}`} className={look}>{inside}</Link> : <button type="button" onClick={() => setPerson(one)} className={look}>{inside}</button>}</li>; })}</ul>}</div>}
            <div className="mt-5 flex items-center justify-between gap-4 border-t border-line pt-4"><span><strong className="block font-semibold">People may write to me</strong><span className="text-sm text-ink-soft">They see your first name and your role, never your email or phone number.</span></span><Toggle on={isOpen} label="People may write to me" onChange={(open) => router.put('/messages/open', { open }, { preserveScroll: true, preserveState: true })} /></div>
        </div>
    );
}

function Words({ person, back, done }: { person: Member; back: () => void; done: () => void }) {
    const form = useForm({ words: '' });
    const first = person.name.split(' ')[0];
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/messages/people/${person.id}`, { onSuccess: done }); }}>
            <button type="button" onClick={back} className="inline-flex min-h-11 items-center gap-2 font-medium text-action-dark"><ArrowLeft size={18} aria-hidden />Choose someone else</button>
            <p className="flex items-center gap-3"><span aria-hidden className="grid size-12 shrink-0 place-items-center overflow-hidden rounded-pill bg-action-soft font-semibold text-action-dark">{person.photo ? <img src={person.photo} alt="" className="size-full object-cover" /> : person.name.slice(0, 1).toUpperCase()}</span><span><strong className="block">{person.name}</strong><span className="text-ink-soft">{person.label}</span></span></p>
            <TextArea label="Your message" required rows={4} maxLength={600} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} />
            <p className="text-ink-soft">You can send one message now, and more, with photos and files, when {first} answers.</p>
            <Button type="submit" className="w-full" busy={form.processing} busyText="Sending"><Send size={18} aria-hidden />Send</Button>
        </form>
    );
}
