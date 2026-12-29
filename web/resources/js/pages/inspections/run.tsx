import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, CloudOff, Maximize2, UserPlus } from '@/ui/icons';
import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react';
import { Qr } from '@/ui/qr';
import { clockDay, clockSpan, clockTime } from '@/lib/clock';
import { sendForm } from '@/lib/post-json';
import { keepWaiting, newKey, readWaiting, type Waiting } from '@/lib/waiting-list';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';

type Person = { id: number; key: string | null; name: string; phone: string | null; email: string | null; people: number; came: string | null; by: string | null; lead: number | null; agreed: boolean };
type Props = { visit: { id: number; address: string; zone: string; start: string; end: string; link: string; agreement: string; over: boolean }; people: Person[] };

export default function Run({ visit, people }: Props) {
    const [adding, setAdding] = useState(false);
    const [big, setBig] = useState(false);
    const [waiting, setWaiting] = useState<Waiting[]>([]);
    const [problem, setProblem] = useState<string | null>(null);
    const [here, setHere] = useState<number[]>([]);
    const sending = useRef(false);
    const change = useCallback((next: Waiting[]) => { keepWaiting(visit.id, next); setWaiting(next); }, [visit.id]);

    /** Sends what waits on this phone, oldest first. What does not arrive stays and is tried again. */
    const flush = useCallback(async () => {
        if (sending.current) return;
        sending.current = true;
        let sent = 0;
        for (const one of readWaiting(visit.id)) {
            const answer = await sendForm(`/inspections/open/${visit.id}/visitors`, { ...one, phone: one.phone || null, email: one.email || null });
            if (answer.ok) { sent++; change(readWaiting(visit.id).filter((other) => other.key !== one.key)); setProblem(null); } else if (!answer.errors.form) { setProblem(`${one.name}: ${Object.values(answer.errors)[0]}`); } else break;
        }
        sending.current = false;
        if (sent > 0) router.reload({ only: ['people'] });
    }, [visit.id, change]);

    useEffect(() => {
        const first = setTimeout(() => { setWaiting(readWaiting(visit.id)); void flush(); }, 0);
        const again = setInterval(() => { if (document.visibilityState === 'visible') { void flush(); if (navigator.onLine) router.reload({ only: ['people'] }); } }, 8000);
        const back = () => void flush();
        window.addEventListener('online', back);
        return () => { clearTimeout(first); clearInterval(again); window.removeEventListener('online', back); };
    }, [visit.id, flush]);

    const came = people.filter((one) => one.came !== null || here.includes(one.id));
    const booked = people.filter((one) => one.came === null && !here.includes(one.id));
    const held = waiting.filter((one) => !people.some((person) => person.key === one.key));
    const inside = came.reduce((sum, one) => sum + one.people, 0) + held.reduce((sum, one) => sum + one.people, 0);
    const mark = async (one: Person) => { setHere([...here, one.id]); const answer = await sendForm(`/inspections/${one.id}/came`, {}); if (!answer.ok) { setHere((now) => now.filter((id) => id !== one.id)); setProblem(answer.errors.form?.startsWith('You seem to be offline') ? `${one.name} is not marked yet. Try again when you have signal.` : answer.errors.form ?? 'That did not work. Please try again.'); } };
    const code = (size: string) => <div className={`${size} rounded-card bg-white p-2`}><Qr link={visit.link} label="Code to check in" className="size-full" /></div>;
    return (
        <>
            <Head title={`Open home, ${visit.address}`} />
            <Link href="/inspections" className="mb-1 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Inspections</Link>
            <h1 className="text-2xl font-bold sm:text-3xl">{visit.address}</h1>
            <p className="mb-4 text-ink-soft">{clockDay(visit.start, visit.zone)}, {clockSpan(visit.start, visit.end, visit.zone)}</p>
            {waiting.length > 0 && <div role="status" className="mb-4 flex items-center gap-3 rounded-control bg-warn-soft px-4 py-3 text-warn"><CloudOff size={21} aria-hidden className="shrink-0" /><span><strong>{waiting.length} {waiting.length === 1 ? 'visitor waits' : 'visitors wait'} on this phone.</strong> They go by themselves when you have signal. Keep this page open.</span></div>}
            {problem && <p role="alert" className="mb-4 font-medium text-bad">{problem} {waiting.length > 0 && <button type="button" className="underline" onClick={() => { change([]); setProblem(null); }}>Remove from this phone</button>}</p>}
            <div className="grid gap-4 lg:grid-cols-[22rem_1fr] lg:items-start lg:gap-5">
                <Card>
                    <div className="grid justify-items-center gap-3 text-center">{code('size-56 sm:size-64')}<p className="text-lg font-semibold">Scan to come in</p><div className="grid w-full gap-2.5"><Button look="line" onClick={() => setBig(true)}><Maximize2 size={18} aria-hidden />Show it big</Button><Button className="min-h-13" onClick={() => setAdding(true)}><UserPlus size={19} aria-hidden />Add a visitor</Button></div></div>
                </Card>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title={`${inside} came`}>{came.length + held.length === 0 ? <Empty title="Nobody yet">Show the code at the door, or add people yourself.</Empty> : <ul>{held.map((one) => <Row key={one.key} name={one.name} people={one.people} detail="On this phone, not sent yet" />)}{came.map((one) => <Row key={one.id} name={one.name} people={one.people} detail={`${one.came ? clockTime(one.came, visit.zone) : 'Now'}${one.by === 'qr' ? ', checked in' : ''}${one.agreed ? '' : ', no contact'}`} lead={one.lead} />)}</ul>}</Card>
                    {booked.length === 0 && !visit.over && <Card title="Booked, not here yet"><p className="text-ink-soft">Nobody waits. Whoever books this open home stands here with the button Is here.</p></Card>}
                    {booked.length > 0 && <Card title={`${booked.length} booked, not here yet`}><ul>{booked.map((one) => <li key={one.id} className="flex items-center gap-3 border-t border-line py-2.5 first:border-0 first:pt-0 last:pb-0"><div className="min-w-0 flex-1"><p className="font-semibold wrap-anywhere">{one.name}{one.people > 1 && ` and ${one.people - 1} more`}</p>{one.phone && <a href={`tel:${one.phone.replace(/[^\d+]/g, '')}`} className="inline-flex min-h-11 items-center text-ink-soft underline">{one.phone}</a>}</div><Button className="w-24 px-3" aria-label={`${one.name} is here`} onClick={() => void mark(one)}>Here</Button></li>)}</ul></Card>}
                    {came.length > 0 && <Card title="After the visit"><p>Thank them the same day, and ask what they think.</p><ButtonLink href="/inspections/follow-up" look={visit.over ? 'action' : 'line'} className="mt-3">Write the thank-you</ButtonLink></Card>}
                </div>
            </div>
            <Dialog title="Add a visitor" open={adding} onClose={() => setAdding(false)}><Add key={waiting.length + people.length} agreement={visit.agreement} add={(one) => { change([...readWaiting(visit.id), one]); void flush(); }} done={() => setAdding(false)} /></Dialog>
            <Dialog title="Scan to come in" open={big} onClose={() => setBig(false)}><div className="grid justify-items-center gap-3 text-center">{code('w-full max-w-sm aspect-square')}<p className="text-xl font-bold">{visit.address}</p><p className="text-ink-soft">Point your phone camera at the code</p></div></Dialog>
        </>
    );
}

function Row({ name, people, detail, lead = null }: { name: string; people: number; detail: string; lead?: number | null }) {
    return <li className="flex items-center gap-3 border-t border-line py-2.5 first:border-0 first:pt-0 last:pb-0"><span aria-hidden className="grid size-9 shrink-0 place-items-center rounded-pill bg-good-soft text-good"><Check size={19} /></span><div className="min-w-0 flex-1"><p className="font-semibold wrap-anywhere">{name}{people > 1 && <span className="ml-2"><Badge>{people} people</Badge></span>}</p><p className="text-sm text-ink-soft">{detail}</p></div>{lead && <Link href={`/leads/${lead}`} className="flex min-h-11 items-center font-semibold text-action-dark hover:underline">Lead</Link>}</li>;
}

function Add({ agreement, add, done }: { agreement: string; add: (one: Waiting) => void; done: () => void }) {
    const [form, setForm] = useState({ name: '', phone: '', email: '', people: '1', agreed: false });
    const [error, setError] = useState<Record<string, string>>({});
    const save = (event: FormEvent, more: boolean) => {
        event.preventDefault();
        // Checked here, because there may be no signal to ask the server.
        const wrong: Record<string, string> = {};
        if (form.name.trim() === '') wrong.name = 'Write a name.';
        if (form.phone && !/^[0-9+() -]{8,20}$/.test(form.phone)) wrong.phone = 'This does not look like a phone number.';
        if (form.email && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(form.email)) wrong.email = 'This does not look like an email.';
        setError(wrong);
        if (Object.keys(wrong).length > 0) return;
        add({ key: newKey(), name: form.name.trim(), phone: form.phone, email: form.email, people: Number(form.people), agreed: form.agreed, at: new Date().toISOString() });
        if (more) setForm({ name: '', phone: '', email: '', people: '1', agreed: false }); else done();
    };
    const text = (key: 'name' | 'phone' | 'email') => ({ value: form[key], error: error[key], onChange: (event: { target: { value: string } }) => setForm({ ...form, [key]: event.target.value }) });
    return (
        <form className="space-y-4" noValidate onSubmit={(event) => save(event, false)}>
            <TextField label="Name" required maxLength={80} autoComplete="off" {...text('name')} />
            <div className="grid grid-cols-[1.7fr_1fr] gap-3"><TextField label="Phone" type="tel" autoComplete="off" {...text('phone')} /><SelectField label="People" options={['1', '2', '3', '4', '5', '6'].map((value) => ({ value, label: value }))} value={form.people} onChange={(event) => setForm({ ...form, people: event.target.value })} /></div>
            <TextField label="Email" type="email" autoComplete="off" {...text('email')} />
            <label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={form.agreed} onChange={(event) => setForm({ ...form, agreed: event.target.checked })} className="mt-0.5 size-6 shrink-0 accent-action" /><span>They said yes to this: <span className="text-ink-soft">{agreement}</span></span></label>
            <div className="grid grid-cols-2 gap-2.5"><Button look="line" className="px-2" onClick={(event) => save(event, true)}>Save, add next</Button><Button type="submit">Save</Button></div>
        </form>
    );
}
