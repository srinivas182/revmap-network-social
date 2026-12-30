import { Head, Link } from '@inertiajs/react';
import { Check } from '@/ui/icons';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { sendForm } from '@/lib/post-json';
import { newKey } from '@/lib/waiting-list';
import { Button } from '@/ui/button';
import { SelectField, TextField } from '@/ui/field';

type Props = { home: null } | { inside: boolean; home: { address: string; host: string; link: string }; code: string; agreement: string; person: { name: string | null; email: string | null; phone: string | null } };

export default function Door(props: Props) {
    return (
        <main className="mx-auto min-h-dvh w-full max-w-md bg-surface px-5 pt-5 pb-10">
            <Head title="Check in" />
            <img src="/brand/logo.webp" alt="Social Real Estate" width="480" height="133" className="h-11 w-auto" />
            {props.home === null ? <div className="mt-10 text-center"><h1 className="text-2xl font-bold">This open home is not on now</h1><p className="mt-2 text-ink-soft">Ask the agent at the door to add you.</p></div> : <CheckIn {...props} />}
        </main>
    );
}

function CheckIn({ inside, home, code, agreement, person }: Extract<Props, { code: string }>) {
    const [form, setForm] = useState({ name: person.name ?? '', email: person.email ?? '', phone: person.phone ?? '', people: '1', member: '', agree: false, company_url: '' });
    // Someone who is signed in is known already.
    const [isMember, setMember] = useState<boolean | null>(person.name ? false : null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [state, setState] = useState<'form' | 'sending' | 'waiting' | 'done'>('form');
    const [key] = useState(newKey);
    const again = useRef<ReturnType<typeof setTimeout>>(undefined);
    useEffect(() => () => clearTimeout(again.current), []);
    const send = async () => {
        const answer = await sendForm(`/in/${code}`, { ...form, member: isMember ? form.member : '', key, people: Number(form.people), email: form.email || null, phone: form.phone || null, agreement });
        if (answer.ok) { setState('done'); return; }
        // No signal: they can walk in, and the phone goes on trying.
        if (answer.errors.form) { setState('waiting'); again.current = setTimeout(() => void send(), 4000); return; }
        setErrors(answer.errors); setState('form');
    };
    const text = (field: 'name' | 'email' | 'phone' | 'member') => ({ value: form[field], error: errors[field], onChange: (event: { target: { value: string } }) => setForm({ ...form, [field]: event.target.value }) });
    if (state === 'done' || state === 'waiting') return <div role="status" className="mt-10 text-center"><span aria-hidden className="mx-auto grid size-20 place-items-center rounded-pill bg-good-soft text-good"><Check size={44} /></span><h1 className="mt-4 text-3xl font-bold">{form.name ? `Welcome, ${form.name.split(' ')[0]}` : 'Welcome'}</h1><p className="mt-2 text-lg">{state === 'done' ? 'You are checked in. Go right in.' : 'Go right in. Your phone has a weak signal and is still sending. Keep this page open.'}</p>{state === 'done' && <Link href={home.link} className="mt-6 flex min-h-13 items-center justify-center rounded-control border border-line-strong font-semibold hover:bg-canvas">Photos and floor plan</Link>}
        {state === 'done' && inside && <Link href="/dashboard" className="mt-3 flex min-h-13 items-center justify-center rounded-control bg-action font-semibold text-white">Open my dashboard</Link>}
        {state === 'done' && isMember === true && !inside && <Link href="/login" className="mt-3 flex min-h-13 items-center justify-center rounded-control bg-action font-semibold text-white">Sign in</Link>}
        {state === 'done' && isMember === false && !inside && <div className="mt-6 rounded-card bg-action-soft p-4"><p className="text-lg font-semibold">Not a member yet?</p><p className="mt-1">It is free. After you join, you come back to this home.</p><Link href="/join?role=buyer" className="mt-3 flex min-h-13 items-center justify-center rounded-control bg-action font-semibold text-white">Join free</Link><p className="mt-3 text-center">A member already? <Link href="/login" className="inline-flex min-h-11 items-center font-semibold text-action-dark underline">Sign in</Link></p></div>}</div>;
    return (
        <form className="mt-6 space-y-4" noValidate onSubmit={(event: FormEvent) => { event.preventDefault(); setState('sending'); void send(); }}>
            <div><h1 className="text-2xl font-bold">Welcome</h1><p className="mt-0.5 text-lg">{home.address}</p></div>
            {!person.name && <fieldset><legend className="mb-2 text-lg font-semibold">Are you a member of Social Real Estate?</legend><div className="grid grid-cols-2 gap-2.5">{([[true, 'Yes'], [false, 'No']] as const).map(([value, word]) => <Button key={word} look={isMember === value ? 'action' : 'line'} aria-pressed={isMember === value} className="min-h-13 text-lg" onClick={() => { setErrors({}); setMember(value); }}>{word}</Button>)}</div></fieldset>}
            {isMember === null ? null : <>
            {isMember ? <TextField label="Your member code or mobile" required help="The code stands in My profile. We know your name, so you type nothing else." maxLength={30} className="text-lg" {...text('member')} /> : <><TextField label="Name" required autoComplete="name" maxLength={80} className="text-lg" {...text('name')} />
            <TextField label="Phone" type="tel" autoComplete="tel" className="text-lg" {...text('phone')} />
            <TextField label="Email" type="email" autoComplete="email" className="text-lg" {...text('email')} /></>}
            <SelectField label="How many people?" options={['1', '2', '3', '4', '5', '6'].map((value) => ({ value, label: value }))} value={form.people} onChange={(event) => setForm({ ...form, people: event.target.value })} />
            <div aria-hidden className="absolute -left-[9999px]"><label>Leave this empty<input tabIndex={-1} autoComplete="off" value={form.company_url} onChange={(event) => setForm({ ...form, company_url: event.target.value })} /></label></div>
            <div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={form.agree} onChange={(event) => setForm({ ...form, agree: event.target.checked })} aria-invalid={!!errors.agree} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{agreement}</span></label>{errors.agree && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.agree}</p>}</div>
            {errors.agreement && <p role="alert" className="font-medium text-bad">{errors.agreement}</p>}
            <Button type="submit" busy={state === 'sending'} busyText="One moment" className="min-h-14 w-full text-lg">Check in</Button></>}
            <p className="text-center text-ink-soft">Rather not? Tell {home.host.split(' at ')[0]} at the door.</p>
        </form>
    );
}
