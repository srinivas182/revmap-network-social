import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatDay, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';

type Row = { id: number; question: string; answer: string; who: string; handed: number; times: number; ai: boolean; at: string; sources: { title: string; href: string }[] };
type Props = { ready: boolean; audience: string; total: number; good: number; helped: number; voted: number; handed: number; general: number; calls: number; callsSre: number; voice: { uses: number; minutes: number; cents: number }; voiceLimit: number; spent: number; limit: number; savesTime: { good: number; total: number }; days: { at: string; total: number }[]; show: 'unknown' | 'bad' | 'refused' | 'general'; rows: Row[]; parts: Record<string, string>; groups: Record<string, string>; may: Record<string, string[]>; help: boolean };
const part = (some: number, all: number) => (all === 0 ? 'None yet' : `${Math.round((some / all) * 100)}%`);
const lists = [['unknown', 'No answer'], ['bad', 'No help'], ['refused', 'We say no'], ['general', 'General']] as const;
const nothing = { unknown: 'Every question had an answer.', bad: 'Nobody said that an answer did not help.', refused: 'Nobody asked for advice we do not give.', general: 'Every answer came from our own pages.' };

export default function Answers(props: Props) {
    const { ready, audience, total, good, helped, voted, handed, general, calls, callsSre, voice, voiceLimit, spent, limit, savesTime, days, show, rows, help } = props;
    return (
        <>
            <Head title="What people ask" />
            <Link href="/admin/ai" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />AI and credits</Link>
            <PageTitle title="What people ask">Ask SRE is on for: {audience.toLowerCase()}. The last 30 days.</PageTitle>
            {!ready && <div className="mb-4"><Notice>It answers without AI now, from help pages, prices and listings. Add the Anthropic key in Integrations for answers in full sentences.</Notice></div>}
            <KpiGrid items={[
                { label: 'Questions', value: formatNumber(total), note: 'Last 30 days', tone: 'plain', trend: days.map((day) => day.total) },
                { label: 'Got an answer', value: part(good, total), note: `${formatNumber(good)} of ${formatNumber(total)}`, tone: total === 0 ? 'plain' : good / total >= 0.8 ? 'good' : 'warn' },
                { label: 'It helped', value: part(helped, voted), note: voted === 0 ? 'Nobody voted yet' : `${formatNumber(voted)} votes`, tone: voted === 0 ? 'plain' : helped / voted >= 0.8 ? 'good' : 'warn' },
                { label: 'Calls booked', value: formatNumber(calls), note: callsSre === 1 ? '1 is with SRE' : `${formatNumber(callsSre)} are with SRE`, tone: calls > 0 ? 'good' : 'plain' },
                { label: 'Saves agents time', value: part(savesTime.good, savesTime.total), note: savesTime.total === 0 ? 'Nobody voted yet' : `${formatNumber(savesTime.total)} votes`, tone: savesTime.total === 0 ? 'plain' : savesTime.good / savesTime.total >= 0.8 ? 'good' : 'warn' },
                ...(voice.uses > 0 ? [{ label: 'Spoken questions', value: formatNumber(voice.uses), note: `${formatNumber(voice.minutes)} min, US$${(voice.cents / 100).toFixed(2)} of US$${formatNumber(voiceLimit)}`, tone: 'plain' as const }] : []),
                { label: 'Free AI this month', value: `US$${spent.toFixed(2)}`, note: `Stops at US$${formatNumber(limit)}`, tone: spent >= limit ? 'bad' : spent >= limit * 0.8 ? 'warn' : 'good' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <Card>
                    <div role="group" aria-label="Show" className="mb-2 grid grid-cols-2 gap-2 sm:grid-cols-4">{lists.map(([key, label]) => <button key={key} type="button" aria-pressed={show === key} onClick={() => router.get('/admin/ai/answers', { show: key }, { preserveScroll: true, preserveState: true })} className={`min-h-11 rounded-control border px-1.5 font-medium ${show === key ? 'border-action bg-action text-white' : 'border-line-strong hover:bg-canvas'}`}>{label}</button>)}</div>
                    {rows.length === 0 ? <Empty title="Nothing here">{nothing[show]}</Empty> : <ul>{rows.map((one) => <li key={one.id} className="border-t border-line py-3.5 first:border-0"><p className="font-semibold wrap-anywhere">{one.question}</p>{show !== 'unknown' && <p className="mt-0.5 whitespace-pre-line wrap-anywhere">{one.answer}</p>}<p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-ink-soft">{one.times > 1 ? `Asked ${formatNumber(one.times)} times, last ${formatDateTime(one.at)}` : `${one.who}, ${formatDateTime(one.at)}`}{one.ai && <Badge tone="info">Written by AI</Badge>}{one.handed > 0 && <Badge tone="good">{one.times > 1 ? `${formatNumber(one.handed)} went to a person` : 'Went to a person'}</Badge>}{one.sources.map((source) => <Link key={source.href} href={source.href} className="font-medium text-action-dark underline">{source.title}</Link>)}</p></li>)}</ul>}
                    {show !== 'refused' && rows.length > 0 && help && <div className="mt-3 rounded-control bg-action-soft p-4 sm:flex sm:items-center sm:gap-4"><p className="flex-1">Write a help page for a question that comes back. The next person gets the answer at once.</p><ButtonLink href="/admin/help" className="mt-3 w-full sm:mt-0 sm:w-auto">Help pages</ButtonLink></div>}
                </Card>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <May {...props} />
                    <Card title="Questions" note="last 14 days"><ColumnChart title="Questions each day" name="Questions" labels={days.map((day) => formatDay(day.at))} values={days.map((day) => day.total)} /><p className="mt-3 text-ink-soft">{formatNumber(handed)} went on to a person. {formatNumber(general)} got general information from AI: read a few under General.</p></Card>
                </div>
            </div>
        </>
    );
}

function May({ parts, groups, may }: Pick<Props, 'parts' | 'groups' | 'may'>) {
    const [group, setGroup] = useState(Object.keys(groups)[0] ?? '');
    const form = useForm({ may, reason: '' });
    const mine = form.data.may[group] ?? [];
    const turn = (key: string) => form.setData('may', { ...form.data.may, [group]: mine.includes(key) ? mine.filter((one) => one !== key) : [...mine, key] });
    const changed = Object.keys(groups).some((key) => [...(form.data.may[key] ?? [])].sort().join() !== [...(may[key] ?? [])].sort().join());
    return (
        <Card title="What it may do">
            <form onSubmit={(event) => { event.preventDefault(); form.put('/admin/ai/answers', { preserveScroll: true, onSuccess: () => form.setData('reason', '') }); }}>
                <select aria-label="For" value={group} onChange={(event) => setGroup(event.target.value)} className="min-h-12 w-full rounded-control border border-line-strong bg-surface px-3.5 font-medium">{Object.entries(groups).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select>
                <ul className="my-2">{Object.entries(parts).filter(([key]) => key !== 'work' || group === 'workers').map(([key, label]) => <li key={key}><label className="flex min-h-11 cursor-pointer items-center gap-3"><input type="checkbox" checked={mine.includes(key)} onChange={() => turn(key)} className="size-6 accent-action" />{label}</label></li>)}</ul>
                {changed && <div className="space-y-3"><TextField label="Why?" help="Kept in the history." required value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} /><Button type="submit" busy={form.processing} className="w-full">Save</Button></div>}
                <p className="mt-2 text-sm text-ink-soft">It never sends, pays or changes anything, and gives no legal, tax or loan advice. That cannot be switched on.</p>
            </form>
        </Card>
    );
}
