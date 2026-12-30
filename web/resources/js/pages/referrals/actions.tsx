import { Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { formatMoney } from '@/lib/format';
import { Button } from '@/ui/button';
import { CodeField } from '@/ui/code-field';
import { SelectField, TextField } from '@/ui/field';
import type { Draft, Mine } from './types';

/** Seconds before a new code can be sent. */
const WAIT = 60;

/** The person reads the code from their own mobile. Only then somebody else hears of them. */
export function Code({ one, done }: { one: Draft; done: () => void }) {
    const form = useForm({ code: '' });
    const [left, setLeft] = useState(WAIT);
    useEffect(() => { if (left <= 0) return; const timer = setTimeout(() => setLeft(left - 1), 1000); return () => clearTimeout(timer); }, [left]);
    // The window takes the first place for the keyboard when it opens. The code comes right after, so typing can start at once.
    const box = useRef<HTMLFormElement>(null);
    useEffect(() => { const timer = setTimeout(() => box.current?.querySelector('input')?.focus(), 150); return () => clearTimeout(timer); }, []);
    const send = (code: string) => { form.transform(() => ({ code })); form.post(`/refer/${one.id}/code`, { preserveScroll: true, onSuccess: done, onError: () => form.setData('code', '') }); };
    return (
        <form ref={box} noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); send(form.data.code); }}>
            <p>We sent a code to the mobile of {one.name}, <strong className="font-semibold">{one.phone}</strong>. Ask them for it. So the agent knows that they are real, and that they agree.</p>
            <CodeField value={form.data.code} onChange={(code) => form.setData('code', code)} onDone={send} error={form.errors.code} />
            <Button type="submit" busy={form.processing} disabled={form.data.code.length < 6} className="min-h-13 w-full">Submit the lead</Button>
            <Button look="line" className="w-full" disabled={left > 0} onClick={() => router.post(`/refer/${one.id}/again`, {}, { preserveScroll: true, onSuccess: () => setLeft(WAIT) })}>{left > 0 ? `Send again in ${left} s` : 'Send again'}</Button>
            <p className="text-sm text-ink-soft">They are not with you now? Close this. The lead waits in your list as “Not submitted”.</p>
        </form>
    );
}

/** The agent sees what it costs before they say yes. The percentage is the same for every seller, and is set on its own page. */
export function Take({ one, rate, done }: { one: Mine; rate: string; done: () => void }) {
    const [example, setExample] = useState('900000');
    const form = useForm({ yes: true, agree: false });
    const cost = Math.round(Number(example.replace(/\D/g, '')) * Number.parseFloat(rate));
    return (
        <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/refer/${one.id}/answer`, { preserveScroll: true, onSuccess: done }); }}>
            <p>You pay only when the home of {one.name} is {one.type === 'seller' ? 'sold' : 'sold by you'}. Then you get an invoice from SRE, to pay in 14 days.</p>
            <p className="rounded-control bg-action-soft px-4 py-3">Your seller lead value is <strong>{rate}</strong> of the sold price. <Link href="/refer/value" className="inline-flex min-h-11 items-center font-semibold text-action-dark underline">Change it</Link></p>
            <TextField label="Example: sold for, $" inputMode="numeric" value={example === '' ? '' : Number(example).toLocaleString('en-AU')} onChange={(event) => setExample(event.target.value.replace(/\D/g, '').slice(0, 10))} />
            <p aria-live="polite">You would pay <strong>{formatMoney(cost)}</strong>, with GST.</p>
            <div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} aria-invalid={!!form.errors.agree} className="mt-0.5 size-6 shrink-0 accent-action" /><span>I agree to pay this part of the sold price when this home is sold.</span></label>{form.errors.agree && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{form.errors.agree}</p>}</div>
            {form.errors.yes && <p role="alert" className="font-medium text-bad">{form.errors.yes}</p>}
            <Button type="submit" className="w-full" busy={form.processing}>Accept</Button>
        </form>
    );
}

export function TakeTenant({ one, least, done }: { one: Mine; least: number; done: () => void }) {
    const form = useForm({ yes: true, fee: String(least), agree: false });
    const errors = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/refer/${one.id}/answer`, { preserveScroll: true, onSuccess: done }); }}>
            <p>You pay only when {one.name} moves into one of your homes. Then you get an invoice from SRE, to pay in 14 days.</p>
            <TextField required label="Your fee ($), with GST" help={`At least $${least}. You may offer more.`} inputMode="numeric" value={form.data.fee} onChange={(event) => form.setData('fee', event.target.value.replace(/\D/g, ''))} error={errors.fee} />
            <div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} aria-invalid={!!errors.agree} className="mt-0.5 size-6 shrink-0 accent-action" /><span>I agree to pay this when this tenant moves in.</span></label>{errors.agree && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.agree}</p>}</div>
            {errors.yes && <p role="alert" className="font-medium text-bad">{errors.yes}</p>}
            <Button type="submit" className="w-full" busy={form.processing}>Accept</Button>
        </form>
    );
}

export function Listed({ one, homes, done }: { one: Mine; homes: Record<string, string>; done: () => void }) {
    const form = useForm({ home: '' });
    const all = Object.entries(homes);
    if (all.length === 0) return <div className="space-y-4"><p>You have no home for sale yet. Make the listing first, then come back and choose it here.</p><Button className="w-full" onClick={() => router.post(`/refer/${one.id}/listing`)}>Make the listing</Button></div>;
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/refer/${one.id}/home`, { onSuccess: done }); }}><p>Choose the home of {one.name}. Then the person who sent them can follow it.</p><SelectField label="Home" options={[{ value: '', label: 'Choose one' }, ...all.map(([value, label]) => ({ value, label }))]} value={form.data.home} onChange={(event) => form.setData('home', event.target.value)} error={form.errors.home} /><Button type="submit" busy={form.processing} className="w-full">Save</Button></form>;
}
