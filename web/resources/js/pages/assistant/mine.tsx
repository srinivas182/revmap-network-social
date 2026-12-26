import { Head, Link, router, useForm } from '@inertiajs/react';
import { Phone, Webcam } from '@/ui/icons';
import { useState } from 'react';
import { clockShortDay, clockTime } from '@/lib/clock';
import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card, Empty, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { SelectField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { ShareDialog } from '@/ui/public/share-dialog';
import { TextArea } from '@/ui/text-area';

type Coming = { id: number; name: string; phone: string | null; about: string; start: string; zone: string; lead: number | null; with: string | null; video: string | null };
type Gap = { id: number; question: string; where: string; times: number };
type Reply = { id: number; question: string; answer: string; where: string };
type Place = { title: string; kind: string; chats: number; calls: number; won: number };
type Hours = { on: boolean; days: Record<string, [string, string]>; state: string };
type Props = {
    numbers: { chats: number; questions: number; good: number; visits: number; calls: number; won: number }; days: { at: string; total: number }[]; coming: Coming[]; others: { id: number; with: string; about: string; at: string }[];
    places: Place[]; gaps: Gap[]; replies: Reply[]; hours: Hours | null; states: string[]; link: { path: string; title: string }; all: boolean;
};
const week = [['1', 'Monday'], ['2', 'Tuesday'], ['3', 'Wednesday'], ['4', 'Thursday'], ['5', 'Friday'], ['6', 'Saturday'], ['7', 'Sunday']] as const;

export default function MyAssistant({ numbers, days, coming, others, places, gaps, replies, hours, states, link, all }: Props) {
    const [sharing, setSharing] = useState(false);
    const [stop, setStop] = useState<Coming | null>(null);
    return (
        <>
            <Head title="My assistant" />
            <PageTitle title="My assistant" actions={<Button onClick={() => setSharing(true)}>Share your assistant</Button>}>{all ? 'How Ask SRE brings leads to your agency. ' : 'How Ask SRE brings leads to you. '}{hours ? 'Whoever comes through your link stays yours for 90 days.' : 'Calls through your link count for you for 90 days.'}</PageTitle>
            <KpiGrid items={[
                { label: 'Chats', value: formatNumber(numbers.chats), note: 'Last 30 days', tone: 'plain', trend: days.map((one) => one.total) },
                { label: 'Got an answer', value: numbers.questions === 0 ? 'None yet' : `${Math.round((numbers.good / numbers.questions) * 100)}%`, note: `${formatNumber(numbers.questions)} questions`, tone: numbers.questions === 0 ? 'plain' : numbers.good / numbers.questions >= 0.8 ? 'good' : 'warn' },
                { label: 'Visits', value: formatNumber(numbers.visits), note: 'Went on to book', tone: numbers.visits > 0 ? 'good' : 'plain' },
                { label: 'Calls booked', value: formatNumber(numbers.calls), note: 'Last 30 days', tone: numbers.calls > 0 ? 'good' : 'plain' },
                { label: 'Won', value: formatNumber(numbers.won), note: 'Last 12 months', tone: numbers.won > 0 ? 'good' : 'plain' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.5fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {(hours || coming.length > 0) && <Card title="Calls to make">{coming.length === 0 ? <Empty title="No call is booked">Share your assistant, and people choose a time by themselves.</Empty> : <ul>{coming.map((one) => <li key={one.id} className="border-t border-line py-3.5 first:border-0 first:pt-0 sm:flex sm:items-center sm:gap-4"><div className="min-w-0 flex-1"><p className="text-lg font-semibold">{clockShortDay(one.start, one.zone)}, {clockTime(one.start, one.zone)}</p><p>{one.lead ? <Link href={`/leads/${one.lead}`} className="inline-flex min-h-11 items-center font-semibold text-action-dark hover:underline">{one.name}</Link> : <strong>{one.name}</strong>}<span className="block">{one.about}</span></p>{one.with && <p className="text-ink-soft">For {one.with}</p>}</div><div className="mt-2.5 grid grid-cols-2 gap-2.5 sm:mt-0 sm:w-60">{one.video ? <a href={one.video} className="flex min-h-11 items-center justify-center gap-2 rounded-control bg-action font-semibold text-white"><Webcam size={18} aria-hidden />Video</a> : <a href={`tel:${(one.phone ?? '').replace(/[^\d+]/g, '')}`} className="flex min-h-11 items-center justify-center gap-2 rounded-control bg-action font-semibold text-white"><Phone size={18} aria-hidden />Call</a>}<Button look="line" onClick={() => setStop(one)}>Cancel</Button></div></li>)}</ul>}</Card>}
                    {(hours || gaps.length > 0 || replies.length > 0) && <Card title="Only you can answer">{gaps.length === 0 ? <p className="text-ink-soft">Every question had an answer.</p> : <><p className="mb-2 text-ink-soft">Answer once. The next person who asks gets it at once.</p><ul>{gaps.map((one) => <GapLine key={one.id} gap={one} />)}</ul></>}</Card>}
                    <Card title="Where they came from" note="last 30 days">{places.length === 0 ? <Empty title="No chat yet">Share your assistant, or one of your homes.</Empty> : <ul>{places.map((one) => <li key={one.kind + one.title} className="flex items-center gap-4 border-t border-line py-3 first:border-0 first:pt-0"><span className="min-w-0 flex-1"><strong className="block font-semibold wrap-anywhere">{one.title}</strong><span className="text-ink-soft">{one.kind === 'home' ? 'Home' : one.kind === 'page' ? 'Agent page' : 'Your link'}, {formatNumber(one.chats)} {one.chats === 1 ? 'chat' : 'chats'}</span></span><span className="shrink-0 text-right"><strong className={`block text-lg ${one.calls > 0 ? 'text-good' : ''}`}>{formatNumber(one.calls)} {one.calls === 1 ? 'call' : 'calls'}</strong><span className="text-ink-soft">{formatNumber(one.won)} won</span></span></li>)}</ul>}</Card>
                    {others.length > 0 && <Card title="Calls through your link" note="made by another agent"><ul>{others.map((one) => <li key={one.id} className="border-t border-line py-3 first:border-0 first:pt-0"><strong className="block font-semibold">{one.with}</strong><span className="text-ink-soft">{one.about}, {formatDateTime(one.at)}</span></li>)}</ul></Card>}
                    {replies.length > 0 && <Card title="Your answers"><ul>{replies.map((one) => <ReplyLine key={one.id} reply={one} />)}</ul></Card>}
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Chats each day" note="last 14 days"><ColumnChart title="Chats each day" name="Chats" labels={days.map((one) => formatDay(one.at))} values={days.map((one) => one.total)} /></Card>
                    {hours && <HoursCard hours={hours} states={states} />}
                    <Card title="Who gets a lead"><ul className="grid gap-2.5"><li><strong>A question about a home:</strong> the agent of that home.</li><li>{hours ? <><strong>On your page or through your link:</strong> you.</> : <><strong>Through your link:</strong> an agent makes the call, and it counts for you.</>}</li><li><strong>None of these:</strong> the visitor chooses one agent.</li></ul><p className="mt-3 text-ink-soft">One person only. We never sell a lead. A chat alone is a number, not a lead.</p></Card>
                </div>
            </div>
            <ShareDialog open={sharing} onClose={() => setSharing(false)} path={link.path} title={link.title} ask />
            <Dialog title="Cancel this call?" open={stop !== null} onClose={() => setStop(null)}>{stop && <StopForm call={stop} done={() => setStop(null)} />}</Dialog>
        </>
    );
}

function StopForm({ call, done }: { call: Coming; done: () => void }) {
    const form = useForm({ reason: '' });
    return <form onSubmit={(event) => { event.preventDefault(); form.post(`/my-assistant/calls/${call.id}/cancel`, { preserveScroll: true, onSuccess: done }); }}><TextArea label={`What do we tell ${call.name}?`} required rows={3} maxLength={300} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} /><div className="mt-5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={done}>Keep it</Button><Button type="submit" look="danger" busy={form.processing}>Cancel it</Button></div></form>;
}

function GapLine({ gap }: { gap: Gap }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ gap: gap.id, answer: '' });
    return (
        <li className="border-t border-line py-3.5 first:border-0">
            <p className="font-semibold wrap-anywhere">{gap.question}</p>
            <p className="text-ink-soft">{gap.where}{gap.times > 1 ? `, asked ${formatNumber(gap.times)} times` : ''}</p>
            {open ? <form className="mt-2.5" onSubmit={(event) => { event.preventDefault(); form.post('/my-assistant/answers', { preserveScroll: true }); }}><TextArea label="Your answer" help="Everyone who asks can read this." required rows={2} maxLength={600} value={form.data.answer} onChange={(event) => form.setData('answer', event.target.value)} error={form.errors.answer} /><div className="mt-2.5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setOpen(false)}>Not now</Button><Button type="submit" busy={form.processing}>Save</Button></div></form>
                : <div className="mt-2.5 grid grid-cols-2 gap-2.5 sm:w-60"><Button onClick={() => setOpen(true)}>Answer</Button><Button look="line" onClick={() => router.post(`/my-assistant/skip/${gap.id}`, {}, { preserveScroll: true })}>Skip</Button></div>}
        </li>
    );
}

function ReplyLine({ reply }: { reply: Reply }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ answer: reply.answer });
    return (
        <li className="border-t border-line py-3.5 first:border-0 first:pt-0">
            <p className="font-semibold wrap-anywhere">{reply.question}</p>
            {open ? <form className="mt-2" onSubmit={(event) => { event.preventDefault(); form.put(`/my-assistant/answers/${reply.id}`, { preserveScroll: true, onSuccess: () => setOpen(false) }); }}><TextArea label="Your answer" required rows={2} maxLength={600} value={form.data.answer} onChange={(event) => form.setData('answer', event.target.value)} error={form.errors.answer} /><div className="mt-2.5 grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => setOpen(false)}>Not now</Button><Button type="submit" busy={form.processing}>Save</Button></div></form>
                : <><p className="wrap-anywhere">{reply.answer}</p><p className="text-sm text-ink-soft">{reply.where}</p><div className="mt-2.5 grid grid-cols-2 gap-2.5 sm:w-60"><Button look="line" onClick={() => setOpen(true)}>Change</Button><Button look="line" onClick={() => router.delete(`/my-assistant/answers/${reply.id}`, { preserveScroll: true })}>Remove</Button></div></>}
        </li>
    );
}

function HoursCard({ hours, states }: { hours: Hours; states: string[] }) {
    const form = useForm<Hours>(hours);
    const errors = form.errors as Record<string, string>;
    const { on, days } = form.data;
    const set = (key: string, value: [string, string] | null) => { form.setData('days', Object.fromEntries([...Object.entries(days).filter(([one]) => one !== key), ...(value ? [[key, value] as const] : [])])); };
    const wrong = errors.days ?? Object.entries(errors).find(([key]) => key.startsWith('days.'))?.[1];
    return (
        <Card title="When people may book a call">
            <form onSubmit={(event) => { event.preventDefault(); form.put('/my-assistant/hours', { preserveScroll: true }); }}>
                <label className="flex min-h-11 cursor-pointer items-center gap-3 font-medium"><input type="checkbox" checked={on} onChange={(event) => form.setData('on', event.target.checked)} className="size-6 accent-action" />Calls are on</label>
                {on && <><ul className="my-2">{week.map(([key, name]) => { const day = days[key]; return <li key={key} className="flex min-h-14 flex-wrap items-center gap-x-3 border-t border-line py-1.5 first:border-0"><label className="flex min-h-11 flex-1 cursor-pointer items-center gap-3"><input type="checkbox" checked={!!day} onChange={(event) => set(key, event.target.checked ? ['09:00', '17:00'] : null)} className="size-6 accent-action" />{name}</label>{day && <span className="grid grid-cols-2 gap-2"><Time label={`${name} from`} value={day[0]} onChange={(value) => set(key, [value, day[1]])} /><Time label={`${name} to`} value={day[1]} onChange={(value) => set(key, [day[0], value])} /></span>}</li>; })}</ul>
                    <SelectField label="Your state" value={form.data.state} onChange={(event) => form.setData('state', event.target.value)} options={states.map((one) => ({ value: one, label: one }))} /></>}
                {wrong && <p role="alert" className="mt-2 font-medium text-bad">{wrong}</p>}
                <Button type="submit" busy={form.processing} disabled={!form.isDirty} className="mt-4 w-full">Save</Button>
                <p className="mt-2 text-sm text-ink-soft">Your open homes and private visits are kept free by themselves.</p>
            </form>
        </Card>
    );
}

const clock = (value: string) => { const [hour = 0, minute = 0] = value.split(':').map(Number); return `${hour % 12 || 12}:${String(minute).padStart(2, '0')} ${hour < 12 ? 'am' : 'pm'}`; };
const halves = Array.from({ length: 33 }, (_, at) => `${String(6 + Math.floor(at / 2)).padStart(2, '0')}:${at % 2 ? '30' : '00'}`);
const Time = ({ label, value, onChange }: { label: string; value: string; onChange: (value: string) => void }) => <select aria-label={label} value={value} onChange={(event) => onChange(event.target.value)} className="min-h-11 w-28 rounded-control border border-line-strong bg-surface px-2">{[...new Set([...halves, value])].sort().map((one) => <option key={one} value={one}>{clock(one)}</option>)}</select>;
