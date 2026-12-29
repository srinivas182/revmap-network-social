import { copyText } from '@/lib/copy';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Check, Circle, Copy } from '@/ui/icons';
import { useState } from 'react';
import { formatDay, formatDateTime, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { HowItWorks } from '@/ui/how-it-works';
import { Badge, Card, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { Ring } from '@/ui/ring';
import { LaunchTabs } from './tabs';

type Line = { key: string; label: string; words: string; who: string; href: string | null; must: boolean; done: boolean; counted: boolean; at: string | null; by: string | null; note: string | null };
const people = ['MCS', 'Wes', 'Lawyer', 'Accountant', 'Outside company'];
const from: Record<string, string> = { MCS: 'What our team still does.', Wes: 'What only Wes can decide or sign.', Lawyer: 'Words that need a yes.', Accountant: 'Money papers that need a yes.', 'Outside company': 'Someone who did not build this looks at it.' };

export default function Launch({ lines, day, daysLeft }: { lines: Line[]; day: string | null; daysLeft: number | null }) {
    const [tick, setTick] = useState<Line | null>(null);
    const [choosing, setChoosing] = useState(false);
    const [copied, setCopied] = useState<string | null>(null);
    const must = lines.filter((one) => one.must);
    const open = must.filter((one) => !one.done);
    const done = lines.filter((one) => one.done).length;
    const copy = (who: string) => {
        const words = lines.filter((one) => one.who === who && !one.done).map((one, index) => `${index + 1}. ${one.label}. ${one.words}`).join('\n');
        void copyText(`Social Real Estate, still needed from ${who}:\n${words}`).then(() => { setCopied(who); setTimeout(() => setCopied(null), 2500); });
    };
    return (
        <>
            <Head title="Launch" />
            <PageTitle title={open.length === 0 ? 'Ready to open' : `${open.length} ${open.length === 1 ? 'thing' : 'things'} before we open`} actions={<Button look="line" onClick={() => setChoosing(true)}>{day ? 'Change the day' : 'Choose the day'}</Button>}>We count what we can see. The rest is done when a person says so, with name and time.</PageTitle>
            <HowItWorks lines={[
                ['This page', 'The last checks before the public can use SRE. It is for the SRE team only.'],
                ['Who does what', 'Every line has an owner. Lines with numbers count themselves, the others need one press when they are done.'],
                ['First agencies', 'A few agencies use the real site before everyone else and tell us each day how it went. That is the pilot.'],
                ['Open in waves', 'One press opens a group of functions, first for the pilot agencies and later for everyone.'],
                ['From the old site', 'Brings the members, homes and links over. A practice run changes nothing.'],
                ['The day', 'The date is a plan. Nothing opens by itself on that day.'],
            ]} />
            <LaunchTabs now="/admin/launch" />
            <KpiGrid items={[
                { label: 'Ready', value: `${done} of ${lines.length}`, note: 'Everything together', tone: open.length === 0 ? 'good' : 'info' },
                { label: 'Must still be done', value: formatNumber(open.length), note: open.length === 0 ? 'The doors may open' : 'Before the doors open', tone: open.length === 0 ? 'good' : 'warn' },
                { label: 'Most waits for', value: open.length === 0 ? 'Nobody' : [...people].sort((a, b) => open.filter((one) => one.who === b).length - open.filter((one) => one.who === a).length)[0] ?? '', note: 'Call them first', tone: 'plain' },
                { label: 'Opening day', value: day ? formatDay(day) : 'No date', note: daysLeft === null ? 'Choose one' : daysLeft < 0 ? 'It has passed' : daysLeft === 0 ? 'Today' : `${daysLeft} ${daysLeft === 1 ? 'day' : 'days'} to go`, tone: daysLeft !== null && daysLeft < 14 && open.length > 0 ? 'bad' : 'plain' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">{people.map((who) => {
                    const mine = lines.filter((one) => one.who === who);
                    const left = mine.filter((one) => !one.done).length;
                    return mine.length > 0 && (
                        <Card key={who}>
                            <div className="mb-3 flex items-center gap-4"><Ring done={mine.length - left} total={mine.length} /><div className="min-w-0 flex-1"><h2 className="text-lg font-semibold">{who}</h2><p className="text-ink-soft">{left === 0 ? 'All done.' : from[who]}</p></div>{left > 0 && <Button look="line" className="w-28 shrink-0 px-3" aria-label={`Copy the list for ${who}`} onClick={() => copy(who)}><Copy size={17} aria-hidden /><span aria-live="polite">{copied === who ? 'Copied' : 'Copy'}</span></Button>}</div>
                            <ul>{mine.map((one) => (
                                <li key={one.key} className="flex items-start gap-3 border-t border-line py-3 last:pb-0">
                                    <span className={`mt-0.5 grid size-7 shrink-0 place-items-center rounded-pill ${one.done ? 'bg-good-soft text-good' : 'bg-canvas text-ink-soft'}`}>{one.done ? <Check size={17} aria-hidden /> : <Circle size={15} aria-hidden />}<span className="sr-only">{one.done ? 'Done' : 'Open'}</span></span>
                                    <span className="min-w-0 flex-1"><span className="flex flex-wrap items-center gap-x-2.5 gap-y-1"><strong className="font-semibold">{one.label}</strong>{!one.done && !one.must && <Badge>Can wait</Badge>}</span><span className="block text-ink-soft">{one.at ? `${one.by ?? 'Someone'}, ${formatDateTime(one.at)}${one.note ? `. ${one.note}` : ''}` : one.words}</span></span>
                                    {one.counted ? (!one.done && one.href && <Link href={one.href} className="inline-flex min-h-11 w-24 shrink-0 items-center justify-center rounded-control border border-line-strong font-semibold hover:bg-canvas" aria-label={`Open: ${one.label}`}>Open</Link>) : <Button look="line" className="w-24 shrink-0 px-3" aria-label={`${one.done ? 'Undo' : 'Done'}: ${one.label}`} onClick={() => (one.done ? router.put(`/admin/launch/steps/${one.key}`, { done: false }, { preserveScroll: true }) : setTick(one))}>{one.done ? 'Undo' : 'Done'}</Button>}
                                </li>
                            ))}</ul>
                        </Card>
                    );
                })}</div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Who has what to do?" note="must be done">{open.length === 0 ? <p>Nobody. We can open.</p> : <RankBars items={people.map((who) => ({ label: who, value: open.filter((one) => one.who === who).length })).filter((one) => one.value > 0).sort((a, b) => b.value - a.value)} />}</Card>
                    <Card title="The opening, in order"><ol className="list-decimal space-y-2 pl-5"><li>Everything on this page that must be done is done.</li><li>Move the data one last time, and look at the samples.</li><li>Point the address at the new server.</li><li>Switches: open “Agencies and buyers” for everyone.</li><li>Tell the members of the old site.</li><li>Watch Platform health and Security watch all day.</li></ol><p className="mt-3 text-ink-soft">Something wrong? Close the wave with one press. Nothing is lost.</p></Card>
                </div>
            </div>
            <Dialog title={tick?.label ?? ''} open={tick !== null} onClose={() => setTick(null)}>{tick && <TickForm key={tick.key} line={tick} done={() => setTick(null)} />}</Dialog>
            <Dialog title="Opening day" open={choosing} onClose={() => setChoosing(false)}><DayForm day={day} done={() => setChoosing(false)} /></Dialog>
        </>
    );
}

function TickForm({ line, done }: { line: Line; done: () => void }) {
    const form = useForm({ done: true, note: '' });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/admin/launch/steps/${line.key}`, { preserveScroll: true, onSuccess: done }); }}><p>{line.words}</p><TextField label="Who said yes, and when?" help="Such as: Wes by email, 4 March. You can leave it empty." maxLength={300} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} error={form.errors.note} /><Button type="submit" className="w-full" busy={form.processing}>It is done</Button></form>;
}

function DayForm({ day, done }: { day: string | null; done: () => void }) {
    const form = useForm({ day: day ?? '' });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put('/admin/launch/day', { preserveScroll: true, onSuccess: done }); }}><TextField future label="Day" type="date" help="It only counts down. Nothing opens by itself." value={form.data.day} onChange={(event) => form.setData('day', event.target.value)} error={form.errors.day} /><Button type="submit" className="w-full" busy={form.processing}>Save</Button></form>;
}
