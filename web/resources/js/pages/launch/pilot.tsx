import { Head, router, useForm } from '@inertiajs/react';
import { Check, Plus } from '@/ui/icons';
import { useState } from 'react';
import { formatDay, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, PageTitle } from '@/ui/card';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { TextArea } from '@/ui/text-area';
import { Mood, moods, Before, type Earlier } from './mood';
import { LaunchTabs } from './tabs';

type Agency = { id: number; name: string; from: string; days: number; agreedAt: string | null; mood: number | null; bad: number; steps: { label: string; at: string | null }[]; moods: { at: string; mood: number | null }[] };
type Day = { id: number; agency: number; day: string; who: string; mood: number; words: string | null; answer: string | null; before: Earlier[] };
type Props = { agencies: Agency[]; need: number; needDays: number; choices: Record<string, string>; days: Day[] };

export default function Pilot({ agencies, need, needDays, choices, days }: Props) {
    const [adding, setAdding] = useState(false);
    const [answer, setAnswer] = useState<Day | null>(null);
    const [leaving, setLeaving] = useState<Agency | null>(null);
    const agreed = agencies.filter((one) => one.agreedAt).length;
    const longest = Math.max(0, ...agencies.map((one) => one.days));
    const waiting = days.filter((one) => one.mood === 1 && !one.answer).length;
    const rated = agencies.filter((one) => one.mood !== null);
    const mean = rated.length === 0 ? null : rated.reduce((sum, one) => sum + (one.mood ?? 0), 0) / rated.length;
    return (
        <>
            <Head title="Pilot" />
            <PageTitle title={waiting > 0 ? `${waiting} bad ${waiting === 1 ? 'day' : 'days'} without an answer` : 'The first agencies'} actions={<Button onClick={() => setAdding(true)}><Plus size={18} aria-hidden />Add an agency</Button>}>They use the real thing before anyone else. Each afternoon we ask how the day was, and each morning the team reads it.</PageTitle>
            <LaunchTabs now="/admin/launch/pilot" />
            <KpiGrid items={[
                { label: 'Pilot agencies', value: formatNumber(agencies.length), note: 'In the pilot now', tone: agencies.length > 0 ? 'good' : 'plain' }, { label: 'Say go live', value: `${Math.min(agreed, need)} of ${need}`, note: agreed >= need ? 'Enough' : 'Needed to open', tone: agreed >= need ? 'good' : 'warn' },
                { label: 'Days so far', value: `${Math.min(longest, needDays)} of ${needDays}`, note: 'The longest one', tone: longest >= needDays ? 'good' : 'info' }, { label: 'How it goes', value: mean === null ? 'No answer yet' : mean >= 2.5 ? 'Good' : mean >= 1.7 ? 'Fine' : 'Bad', note: 'Last 14 days', tone: mean === null ? 'plain' : mean >= 2.5 ? 'good' : mean >= 1.7 ? 'warn' : 'bad' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.5fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {agencies.length === 0 && <Card><Empty title="No agency yet">Start with one that others look up to. In Geelong that is Real Estate Geelong.</Empty></Card>}
                    {agencies.map((one) => (
                        <Card key={one.id}>
                            <div className="flex items-start justify-between gap-3"><div className="min-w-0"><h2 className="text-lg font-semibold">{one.name}</h2><p className="text-ink-soft">{one.days === 0 ? `Starts ${formatDay(one.from)}` : `Day ${one.days + 1}, since ${formatDay(one.from)}`}</p></div>{one.agreedAt ? <Badge tone="good">Says go live</Badge> : <Badge>Trying it</Badge>}</div>
                            <ul className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">{one.steps.map((step) => <li key={step.label} className={`rounded-control p-3 ${step.at ? 'bg-good-soft' : 'bg-canvas'}`}><span className="flex items-center gap-1.5 text-sm text-ink-soft">{step.at && <Check size={16} aria-hidden className="text-good" />}{step.label}</span><strong className="font-semibold">{step.at ? formatDay(step.at) : 'Not yet'}</strong></li>)}</ul>
                            <div className="mt-4"><p className="mb-1.5 text-sm text-ink-soft">How was each day? Last 14 days</p><ol className="flex gap-1">{one.moods.map((day) => { const mood = moods.find((some) => some.value === day.mood); return <li key={day.at} title={`${formatDay(day.at)}: ${mood?.label ?? 'no answer'}`} className={`grid h-10 flex-1 place-items-center rounded ${mood?.soft ?? 'bg-canvas'}`}>{mood && <mood.Icon size={18} aria-hidden />}<span className="sr-only">{formatDay(day.at)}: {mood?.label ?? 'no answer'}</span></li>; })}</ol></div>
                            <Button look="line" className="mt-4 w-full sm:w-44" onClick={() => setLeaving(one)}>End their pilot</Button>
                        </Card>
                    ))}
                </div>
                <Card title="What they say">{days.length === 0 ? <Empty title="Nothing yet">From 3 pm their dashboard asks how the day was.</Empty> : <ul>{days.map((one) => <li key={one.id} className="border-t border-line py-3.5 first:border-0 first:pt-0"><p className="flex flex-wrap items-center justify-between gap-2"><Mood value={one.mood} size={20} /><span className="text-sm text-ink-soft">{one.who}, {formatDay(one.day)}</span></p>{one.words && <p className="mt-1.5 whitespace-pre-line wrap-anywhere">{one.words}</p>}<Before all={one.before} />{one.answer ? <p className="mt-2 rounded-control bg-canvas px-3.5 py-2.5"><strong>SRE:</strong> {one.answer}</p> : one.words && <Button look="line" className="mt-2.5 w-full" onClick={() => setAnswer(one)}>Answer {one.who.split(' ')[0]}</Button>}</li>)}</ul>}</Card>
            </div>
            <Dialog title="Add a pilot agency" open={adding} onClose={() => setAdding(false)}><Add choices={choices} done={() => setAdding(false)} /></Dialog>
            <Dialog title={answer ? `Answer ${answer.who.split(' ')[0]}` : ''} open={answer !== null} onClose={() => setAnswer(null)}>{answer && <Answer key={answer.id} day={answer} done={() => setAnswer(null)} />}</Dialog>
            <Dialog title={leaving ? `End the pilot of ${leaving.name}?` : ''} open={leaving !== null} onClose={() => setLeaving(null)}><div className="space-y-4"><p>They no longer see what is only open for pilot agencies. Their homes, leads and answers stay.</p><Button look="danger" className="w-full" onClick={() => router.delete(`/admin/launch/pilot/${leaving?.id}`, { preserveScroll: true, onSuccess: () => setLeaving(null) })}>End it</Button></div></Dialog>
        </>
    );
}

function Add({ choices, done }: { choices: Record<string, string>; done: () => void }) {
    const form = useForm(() => ({ agency: '', from: new Date().toISOString().slice(0, 10) }));
    const all = Object.entries(choices);
    if (all.length === 0) return <p>No other approved agency has joined yet. They join, we approve them, and then they are here.</p>;
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/admin/launch/pilot', { onSuccess: done }); }}><SelectField label="Agency" options={[{ value: '', label: 'Choose one' }, ...all.map(([value, label]) => ({ value, label }))]} value={form.data.agency} onChange={(event) => form.setData('agency', event.target.value)} error={form.errors.agency} /><TextField label="First day" type="date" required value={form.data.from} onChange={(event) => form.setData('from', event.target.value)} error={form.errors.from} /><Button type="submit" className="w-full" busy={form.processing}>Add them</Button></form>;
}

function Answer({ day, done }: { day: Day; done: () => void }) {
    const form = useForm({ answer: '' });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/admin/launch/pilot/days/${day.id}`, { preserveScroll: true, onSuccess: done }); }}>{day.words && <blockquote className="border-l-4 border-line-strong pl-4 wrap-anywhere">{day.words}</blockquote>}<TextArea label="Your answer" required rows={4} maxLength={1000} value={form.data.answer} onChange={(event) => form.setData('answer', event.target.value)} error={form.errors.answer} /><Button type="submit" className="w-full" busy={form.processing}>Send</Button></form>;
}
