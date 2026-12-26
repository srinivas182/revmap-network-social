import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button, ButtonLink } from '@/ui/button';
import { Card } from '@/ui/card';
import { SelectField, TextField } from '@/ui/field';
import { BellRing, CircleCheck } from '@/ui/icons';
import { PlaceBox } from '@/ui/place-box';
import { SiteShell, wide } from '@/ui/public/site-shell';

type Place = { slug: string; label: string };

/** One email when we open in a suburb. */
export default function WaitingList({ suburb, isOpen, what, email, done }: { suburb: Place | null; isOpen: boolean; what: Record<string, string>; email: string | null; done: string | null }) {
    const form = useForm({ suburb: suburb?.slug ?? '', email: email ?? '', what: 'buy', agree: false });
    const [typed, setTyped] = useState(suburb?.label ?? '');
    const errors = form.errors as Record<string, string>;
    return (
        <SiteShell title="Tell me when you open">
            <div className={`${wide} grid place-items-center py-10 md:py-16`}><div className="w-full max-w-lg">
                {done ? <Card><div role="status" className="py-6 text-center"><CircleCheck size={48} aria-hidden className="mx-auto text-good" /><h1 className="mt-3 text-2xl font-bold">You hear from us</h1><p className="mt-2 text-ink-soft">One email on the day we open in {done}. Then we forget your address.</p><div className="mt-6 grid gap-2.5 sm:grid-cols-2"><ButtonLink href="/waiting" look="line" className="w-full">Another suburb</ButtonLink><ButtonLink href="/search" className="w-full">See homes now</ButtonLink></div></div></Card>
                    : isOpen && suburb ? <Card><div className="py-6 text-center"><CircleCheck size={48} aria-hidden className="mx-auto text-good" /><h1 className="mt-3 text-2xl font-bold">We are open in {suburb.label.split(',')[0]}</h1><p className="mt-2 text-ink-soft">Have a look at the homes, and press Alert me to hear about new ones.</p><ButtonLink href={`/suburb/${suburb.slug}`} className="mt-6 w-full">See the suburb</ButtonLink></div></Card>
                    : <Card>
                        <div className="mb-5 flex items-start gap-3.5"><span aria-hidden className="grid size-12 shrink-0 place-items-center rounded-2xl bg-action-soft text-action-dark"><BellRing size={24} /></span><div><h1 className="text-2xl font-bold">Tell me when you open</h1><p className="mt-1 text-ink-soft">We open area by area. You get one email when it is your turn, and no other.</p></div></div>
                        <form onSubmit={(event) => { event.preventDefault(); form.post('/waiting'); }} className="space-y-4">
                            <div><PlaceBox<Place> label="Your suburb" value={typed} onChange={(value) => { setTyped(value); form.setData('suburb', ''); }} address="/places/suburbs" words={(one) => one.label} onPick={(one) => { setTyped(one.label); form.setData('suburb', one.slug); }} placeholder="Suburb or postcode" />{errors.suburb && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.suburb}</p>}</div>
                            <SelectField label="What brings you here?" value={form.data.what} onChange={(event) => form.setData('what', event.target.value)} options={Object.entries(what).map(([value, label]) => ({ value, label }))} />
                            <TextField label="Email" type="email" required maxLength={190} autoComplete="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={errors.email} />
                            <div><label className="flex cursor-pointer items-start gap-3"><input type="checkbox" checked={form.data.agree} onChange={(event) => form.setData('agree', event.target.checked)} className="mt-1 size-5 shrink-0 accent-action" /><span>Write to me once when you open there. I can stop it with one press.</span></label>{errors.agree && <p role="alert" className="mt-1.5 text-sm font-medium text-bad">{errors.agree}</p>}</div>
                            <Button type="submit" className="min-h-13 w-full" busy={form.processing} busyText="Saving">Tell me</Button>
                        </form>
                    </Card>}
            </div></div>
        </SiteShell>
    );
}
