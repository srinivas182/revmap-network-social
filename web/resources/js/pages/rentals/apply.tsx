import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Check } from '@/ui/icons';
import { useState } from 'react';
import type { Card as Home } from '@/pages/search/types';
import { Button, ButtonLink } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';
import { SelectField, TextField, Toggle } from '@/ui/field';
import { Papers, RenterForm, type Mine } from './parts';

type Props = Mine & { home: Home; applied: boolean; keepMonths: number; deleteDays: number };

export default function Apply(props: Props) {
    const { home, form: saved, missing, applied, keepMonths, deleteDays } = props;
    const [editing, setEditing] = useState(saved === null);
    const form = useForm({ move_on: '', months: '12', people: '1', may_keep: false, code: '', sure: false });
    const wrong = (form.errors as Record<string, string>).form;
    return (
        <>
            <Head title="Apply for a rental" />
            <Link href={`/property/${home.slug}`} className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />Back to the home</Link>
            <PageTitle title="Apply for this rental">{home.address}, {home.price}</PageTitle>
            {applied ? <Card><p className="text-lg font-semibold">You applied for this home already.</p><ButtonLink href="/renting" className="mt-4">See where it stands</ButtonLink></Card> : <div className="grid gap-4 lg:grid-cols-[1.5fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Your form">{editing ? <RenterForm mine={props} done={() => setEditing(false)} /> : <div className="flex flex-wrap items-center justify-between gap-3"><p className="flex items-center gap-2 font-medium text-good"><Check size={20} aria-hidden />Filled in{saved?.name && ` for ${saved.name}`}</p><Button look="line" onClick={() => setEditing(true)}>Look or change</Button></div>}</Card>
                    <Papers {...props} />
                </div>
                <Card title="This home" className="lg:sticky lg:top-4">
                    <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.transform((now) => ({ ...now, code: now.code || null }) as unknown as typeof now); form.post(`/apply/${home.id}`, { preserveScroll: true }); }}>
                        <TextField future label="When do you want to move in?" type="date" required value={form.data.move_on} onChange={(event) => form.setData('move_on', event.target.value)} error={form.errors.move_on} />
                        <div className="grid grid-cols-2 gap-4"><SelectField label="For how long?" options={[['6', '6 months'], ['12', '1 year'], ['24', '2 years'], ['36', '3 years']].map(([value, label]) => ({ value: value ?? '', label: label ?? '' }))} value={form.data.months} onChange={(event) => form.setData('months', event.target.value)} /><TextField label="People who live there" type="number" min={1} max={20} required value={form.data.people} onChange={(event) => form.setData('people', event.target.value)} error={form.errors.people} /></div>
                        <TextField label="Code from someone you move in with" maxLength={8} help="Each adult applies. Leave it empty if you are the first." value={form.data.code} onChange={(event) => form.setData('code', event.target.value.toUpperCase())} error={form.errors.code} />
                        <div className="flex items-center justify-between gap-3 rounded-control bg-canvas px-4 py-2"><span><span className="block font-medium">Keep me in mind for other homes</span><span className="text-sm text-ink-soft">{form.data.may_keep ? `The agent keeps your form for ${keepMonths} months.` : `After a no, it is deleted in ${deleteDays} days.`}</span></span><Toggle on={form.data.may_keep} label="Keep me in mind for other homes" onChange={(on) => form.setData('may_keep', on)} /></div>
                        {missing.length > 0 && <Notice tone="warn">You can send it now. It helps to add: {missing.map((one) => one.charAt(0).toLowerCase() + one.slice(1)).join('; ')}.</Notice>}
                        <label className="flex min-h-11 cursor-pointer items-center gap-3"><input type="checkbox" className="size-6 shrink-0 accent-[var(--color-action)]" checked={form.data.sure} onChange={(event) => form.setData('sure', event.target.checked)} />Everything is true, and the people I named know about it</label>{form.errors.sure && <p role="alert" className="font-medium text-bad">{form.errors.sure}</p>}
                        {wrong && <p role="alert" className="font-medium text-bad">{wrong}</p>}
                        <Button type="submit" className="min-h-13" busy={form.processing} busyText="Sending" disabled={saved === null || !form.data.sure}>Send my application</Button>
                        <p className="text-sm text-ink-soft">Free. You never pay to apply, and you never have to offer more than the rent.</p>
                    </form>
                </Card>
            </div>}
        </>
    );
}
