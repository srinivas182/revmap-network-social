import { Head, router, useForm } from '@inertiajs/react';
import { formatDay } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { StepsLine } from '@/ui/steps-line';
import { TextArea } from '@/ui/text-area';
import { Mood, moods, Before, type Earlier } from './mood';

type Day = { id: number; day: string; who: string; mood: number; words: string | null; answer: string | null; before: Earlier[] };
type Props = { from: string; steps: { label: string; done: boolean }[]; today: { mood: number; words: string | null } | null; days: Day[]; mayAgree: boolean; agreedAt: string | null };
const short: Record<string, string> = { Joined: 'Joined', 'CRM sends homes': 'Homes come in', 'First home live': 'A home is live', 'First lead': 'First lead' };

export default function MyPilot({ from, steps, today, days, mayAgree, agreedAt }: Props) {
    const form = useForm({ mood: today?.mood ?? 0, words: today?.words ?? '' });
    return (
        <>
            <Head title="Pilot" />
            <PageTitle title="You are one of the first">Since {formatDay(from)}. What you tell us today is what we mend tomorrow.</PageTitle>
            <StepsLine label="How far you are" steps={steps.map((one) => ({ ...one, label: short[one.label] ?? one.label }))} />
            <div className="grid gap-4 lg:grid-cols-2 lg:items-start lg:gap-5">
                <Card title="How was today?">
                    <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/pilot', { preserveScroll: true }); }}>
                        <div role="radiogroup" aria-label="How was today?" className="grid grid-cols-3 gap-2.5">{moods.map(({ value, label, Icon, soft }) => <button key={value} type="button" role="radio" aria-checked={form.data.mood === value} onClick={() => form.setData('mood', value)} className={`flex min-h-24 flex-col items-center justify-center gap-1.5 rounded-card border-2 font-semibold ${form.data.mood === value ? `border-current ${soft}` : 'border-line hover:bg-canvas'}`}><Icon size={34} aria-hidden />{label}</button>)}</div>
                        {form.errors.mood && <p role="alert" className="font-medium text-bad">{form.errors.mood}</p>}
                        <TextArea label={form.data.mood === 1 ? 'What went wrong?' : 'Anything to tell us?'} rows={3} maxLength={1000} value={form.data.words} onChange={(event) => form.setData('words', event.target.value)} error={form.errors.words} />
                        <Button type="submit" className="w-full" busy={form.processing}>{today ? 'Change my answer' : 'Send'}</Button>
                    </form>
                </Card>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {mayAgree && <Card title="Ready to go live?">{agreedAt ? <><Notice tone="good">You said yes on {formatDay(agreedAt)}. Thank you.</Notice><Button look="line" className="mt-4 w-full" onClick={() => router.post('/pilot/agree', { yes: false }, { preserveScroll: true })}>Not yet after all</Button></> : <><p>Press yes when you would show SRE to a friend who sells homes. We open for everyone only after that.</p><Button className="mt-4 w-full" onClick={() => router.post('/pilot/agree', { yes: true }, { preserveScroll: true })}>Yes, go live</Button></>}</Card>}
                    <Card title="Your days">{days.length === 0 ? <Empty title="Nothing yet">Your answers, and ours, come here.</Empty> : <ul>{days.map((one) => <li key={one.id} className="border-t border-line py-3 first:border-0 first:pt-0"><p className="flex items-center justify-between gap-2"><Mood value={one.mood} size={20} /><span className="text-sm text-ink-soft">{one.who}, {formatDay(one.day)}</span></p>{one.words && <p className="mt-1 wrap-anywhere">{one.words}</p>}<Before all={one.before} />{one.answer && <p className="mt-2 rounded-control bg-canvas px-3.5 py-2.5"><Badge tone="info">SRE</Badge> {one.answer}</p>}</li>)}</ul>}</Card>
                </div>
            </div>
        </>
    );
}
