import { Check } from '@/ui/icons';
import { useEffect, useState, type FormEvent } from 'react';
import { count } from '@/lib/measure';
import { sendForm } from '@/lib/post-json';
import { Button, ButtonLink } from '@/ui/button';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { TextArea } from '@/ui/text-area';

type To = { members?: boolean; to: string; agreement: string; types: { key: string; label: string; needsWords: boolean }[]; name: string | null; email: string | null; phone: string | null };

/** One short form for a home, an agent and an advert. The box starts empty, and the words beside it are the ones we keep. */
export function AskForm({ kind, id, rental = false, words = '', want, done }: { kind: 'home' | 'agent' | 'advert'; id: number; rental?: boolean; words?: string; /** What is chosen already when it opens, such as visit. */ want?: string; done: () => void }) {
    const [to, setTo] = useState<To | null | false>(null);
    const [form, setForm] = useState({ name: '', email: '', phone: '', message: words, wants: (want ? [want] : []) as string[], agree: false, company_url: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [sent, setSent] = useState<{ talk?: number | null } | null>(null);
    useEffect(() => {
        const stop = new AbortController();
        fetch(`/ask/${kind}/${id}`, { headers: { Accept: 'application/json' }, signal: stop.signal }).then(async (answer) => {
            if (!answer.ok) { setTo(false); return; }
            const found = (await answer.json()) as To;
            setTo(found);
            setForm((now) => ({ ...now, name: now.name || (found.name ?? ''), email: now.email || (found.email ?? ''), phone: now.phone || (found.phone ?? '') }));
        }).catch(() => { if (!stop.signal.aborted) setTo(false); });
        return () => stop.abort();
    }, [kind, id]);
    if (to === null) return <p role="status" className="py-8 text-center text-ink-soft">One moment</p>;
    if (to === false) return <p role="alert" className="py-6 text-center">This form is not open now. Please call instead.</p>;
    if (to.members) return <div className="py-3 text-center"><p className="text-lg font-semibold">Sign in to ask {to.to}</p><p className="mt-1 text-ink-soft">It is free. Then you come back here, and see the answer in your enquiries.</p><div className="mt-5 grid grid-cols-2 gap-2.5"><ButtonLink look="line" href="/login">Sign in</ButtonLink><ButtonLink href="/join?role=buyer">Join free</ButtonLink></div></div>;
    if (sent) return <div role="status" className="py-4 text-center"><span aria-hidden className="mx-auto grid size-14 place-items-center rounded-pill bg-good-soft text-good"><Check size={30} /></span><p className="mt-3 text-xl font-bold">Sent to {to.to}</p><p className="mt-1 text-ink-soft">{sent.talk ? 'The answer comes in your messages.' : 'They answer you directly.'}</p><div className={`mt-5 grid gap-2.5 ${sent.talk ? 'grid-cols-2' : ''}`}><Button look={sent.talk ? 'line' : 'action'} onClick={done}>Done</Button>{sent.talk && <ButtonLink href={`/messages/${sent.talk}`}>Open it</ButtonLink>}</div></div>;
    const send = async (event: FormEvent) => {
        event.preventDefault();
        setBusy(true);
        const answer = await sendForm<{ ok: boolean; talk?: number | null }>(`/ask/${kind}/${id}`, { ...form, email: form.email || null, phone: form.phone || null, agreement: to.agreement });
        setBusy(false);
        if (answer.ok) { count('ask'); setSent(answer.answer); } else setErrors(answer.errors);
    };
    const text = (key: 'name' | 'email' | 'phone') => ({ value: form[key], error: errors[key], onChange: (event: { target: { value: string } }) => setForm({ ...form, [key]: event.target.value }) });
    const turn = (key: string) => setForm({ ...form, wants: form.wants.includes(key) ? form.wants.filter((one) => one !== key) : [...form.wants, key] });
    return (
        <form onSubmit={send} className="space-y-4" noValidate>
            {to.types.length > 0 && <fieldset><legend className="mb-2 font-medium">What do you want?</legend><div className="flex flex-wrap gap-2">{to.types.filter(({ key }) => !rental || key !== 'contract').map(({ key, label }) => <label key={key} className="flex min-h-11 cursor-pointer items-center rounded-pill border border-line-strong px-4 font-medium has-checked:border-action has-checked:bg-action has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-action"><input type="checkbox" className="sr-only" checked={form.wants.includes(key)} onChange={() => turn(key)} />{label}</label>)}</div></fieldset>}
            <TextArea label={kind === 'advert' ? 'What do you need?' : 'Your message'} rows={3} maxLength={2000} required={form.wants.length === 0 || to.types.some((one) => one.needsWords && form.wants.includes(one.key))} value={form.message} onChange={(event) => setForm({ ...form, message: event.target.value })} error={errors.message} />
            <TextField label="Name" required autoComplete="name" maxLength={80} {...text('name')} />
            <div className="grid gap-4 sm:grid-cols-2"><TextField label="Phone" type="tel" autoComplete="tel" {...text('phone')} /><TextField label="Email" type="email" autoComplete="email" {...text('email')} /></div>
            <div aria-hidden className="absolute -left-[9999px]"><label>Leave this empty<input tabIndex={-1} autoComplete="off" value={form.company_url} onChange={(event) => setForm({ ...form, company_url: event.target.value })} /></label></div>
            <div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={form.agree} onChange={(event) => setForm({ ...form, agree: event.target.checked })} aria-invalid={!!errors.agree} className="mt-0.5 size-6 shrink-0 accent-action" /><span>{to.agreement}</span></label>{errors.agree && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.agree}</p>}</div>
            {(errors.form || errors.agreement) && <p role="alert" className="font-medium text-bad">{errors.form ?? errors.agreement}</p>}
            <Button type="submit" busy={busy} busyText="Sending" className="min-h-13 w-full">Send</Button>
        </form>
    );
}

export function AskDialog({ open, onClose, title, kind, id, rental, words, want }: { open: boolean; onClose: () => void; title: string; kind: 'home' | 'agent' | 'advert'; id: number; rental?: boolean; words?: string; want?: string }) {
    return <Dialog title={title} open={open} onClose={onClose}><AskForm kind={kind} id={id} rental={rental} words={words} want={want} done={onClose} /></Dialog>;
}
