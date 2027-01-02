import { Head, router, useForm } from '@inertiajs/react';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Empty } from '@/ui/card';
import { Toggle } from '@/ui/field';
import { BedDouble, Check } from '@/ui/icons';
import { TextArea } from '@/ui/text-area';
import { useState } from 'react';
import { StayHead, stayButton } from './parts';

type One = { id: number; name: string; words: string; answer: string | null; isOpen: boolean; at: string; stay: string; slug: string; photo: string | null };

/** What people ask the owner. What waits stands first. */
export default function Questions({ questions }: { questions: One[] }) {
    const waits = questions.filter((one) => one.answer === null);
    const done = questions.filter((one) => one.answer !== null);
    return (
        <>
            <Head title="Questions" />
            <StayHead title="Questions">{waits.length === 0 ? 'Nobody waits for you.' : `${waits.length} ${waits.length === 1 ? 'person waits' : 'people wait'} for your answer. SRE cannot answer for you.`}</StayHead>
            {questions.length === 0 && <div className="rounded-3xl bg-surface p-6 shadow-sm"><Empty title="No questions yet">When somebody asks about your home, it comes here, and you get an email.</Empty></div>}
            <ul className="grid gap-4">{waits.map((one) => <li key={one.id}><Row one={one} /></li>)}</ul>
            {done.length > 0 && <><h2 className="mt-8 mb-3 text-2xl font-bold">Answered</h2><ul className="grid gap-4">{done.map((one) => <li key={one.id}><Row one={one} /></li>)}</ul></>}
        </>
    );
}

function Row({ one }: { one: One }) {
    const [changes, setChanges] = useState(one.answer === null);
    const form = useForm({ answer: one.answer ?? '', isOpen: one.answer === null ? true : one.isOpen });
    return (
        <article className="rounded-3xl bg-surface p-5 shadow-sm ring-1 ring-line sm:p-6">
            <div className="flex items-center gap-3">{one.photo ? <img src={one.photo} alt="" loading="lazy" className="size-14 shrink-0 rounded-2xl object-cover" /> : <span className="grid size-14 shrink-0 place-items-center rounded-2xl bg-stay-soft text-stay"><BedDouble size={26} aria-hidden /></span>}<p className="min-w-0"><strong className="block leading-tight">{one.stay}</strong><span className="text-sm text-ink-soft">{one.name}, {formatDateTime(one.at)}</span></p></div>
            <p className="mt-3 text-lg font-semibold whitespace-pre-line wrap-anywhere">{one.words}</p>
            {!changes && <><p className="mt-2 whitespace-pre-line wrap-anywhere">{one.answer}</p><p className="mt-2 flex items-center gap-1.5 text-sm text-ink-soft">{one.isOpen ? <><Check size={16} aria-hidden className="text-good" />On the page, for everybody</> : 'Only for the person who asked'}</p><Button look="line" className="mt-3 rounded-2xl!" onClick={() => setChanges(true)}>Change it</Button></>}
            {changes && <form noValidate className="mt-3 space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/host/questions/${one.id}`, { preserveScroll: true, onSuccess: () => setChanges(false) }); }}>
                <TextArea label="Your answer" required rows={3} maxLength={1000} value={form.data.answer} onChange={(event) => form.setData('answer', event.target.value)} error={form.errors.answer} />
                <div className="flex items-center justify-between gap-4 rounded-2xl border border-line p-3"><span><strong className="block">Show it on the page</strong><span className="text-sm text-ink-soft">Without the name. Then Ask SRE answers the next person with your words.</span></span><Toggle on={form.data.isOpen} label="Show it on the page" onChange={(on) => form.setData('isOpen', on)} /></div>
                <div className="grid gap-2.5 sm:flex"><Button type="submit" busy={form.processing} className={`${stayButton} px-8`}>{one.answer === null ? `Send to ${one.name}` : 'Save'}</Button><Button look="line" className="min-h-13 rounded-2xl!" onClick={() => (one.answer === null ? router.delete(`/host/questions/${one.id}`, { preserveScroll: true }) : setChanges(false))}>{one.answer === null ? 'No answer needed' : 'Cancel'}</Button></div>
            </form>}
        </article>
    );
}
