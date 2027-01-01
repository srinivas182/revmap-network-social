import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ChooseField, homeChoice } from '@/ui/choose-field';
import { ChartColumn, FileText, House } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime } from '@/lib/format';
import { sendForm } from '@/lib/post-json';
import { dollars, FactsForm, noFacts, reasons, toBody, type Asked, type Used } from '@/pages/market/parts';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { TextArea } from '@/ui/text-area';

export type Report = { id: number; kind: string; label: string; title: string; at: string; mayShare: boolean; link: string | null; until: string | null; opened: number; openedAt: string | null };
type Props = { mine: Report[]; homes: Record<string, string>; periods: number[]; isTeam: boolean; hasTeam: boolean; mayPrice: boolean };

export default function Made({ mine, homes, periods, isTeam, hasTeam, mayPrice }: Props) {
    const [open, setOpen] = useState<'price' | 'home' | 'team' | null>(null);
    const kinds = [
        ...(mayPrice ? [{ key: 'price' as const, icon: FileText, title: 'Price report', words: 'For someone who thinks about selling. A range, the sales behind it and your view.', does: 'Make one' }] : []),
        { key: 'home' as const, icon: House, title: 'Home report', words: 'For your seller. Who looked, asked, saved and came.', does: 'Choose a home' }, ...(hasTeam ? [{ key: 'team' as const, icon: ChartColumn, title: isTeam ? 'Team report' : 'My results', words: isTeam ? 'For your meeting. Sales, leads and answers by agent.' : 'Your sales, leads and answers.', does: 'Choose the time' }] : []),
    ];
    return (
        <>
            <Head title="Reports" />
            <PageTitle title="Reports">Ready at once. Share a link, or print it.</PageTitle>
            <ul className={`mb-4 grid gap-4 lg:mb-5 lg:gap-5 ${kinds.length === 3 ? 'md:grid-cols-3' : 'md:grid-cols-2'}`}>{kinds.map(({ key, icon: Icon, title, words, does }) => <li key={key} className="flex flex-col rounded-card border border-line bg-surface p-5"><Icon size={26} aria-hidden className="text-action-dark" /><h2 className="mt-3 text-xl font-bold">{title}</h2><p className="mt-1 mb-5 text-ink-soft">{words}</p><Button className="mt-auto w-full" onClick={() => setOpen(key)}>{does}</Button></li>)}</ul>
            <Card title="Made before"><DataTable caption="My reports" rows={mine} rowKey={(one) => one.id} empty={<Empty title="No report yet">The ones you make stay here.</Empty>} columns={[{ key: 'title', label: 'Report', cell: (one) => <Link href={`/reports/${one.id}`} className="inline-flex min-h-11 items-center text-action-dark hover:underline">{one.title}</Link> }, { key: 'kind', label: 'Kind', cell: (one) => one.label }, { key: 'at', label: 'Made', cell: (one) => formatDateTime(one.at) }, { key: 'link', label: 'Link', cell: (one) => (one.link ? <Badge tone={one.opened > 0 ? 'good' : 'info'}>{one.opened > 0 ? `Opened ${one.opened} ${one.opened === 1 ? 'time' : 'times'}` : 'Shared'}</Badge> : null) }]} /></Card>
            <Dialog title={kinds.find((one) => one.key === open)?.title ?? ''} open={open !== null} onClose={() => setOpen(null)}>{open === 'price' ? <PriceForm /> : open === 'home' ? <HomeForm homes={homes} periods={periods} /> : open === 'team' ? <TeamForm periods={periods} /> : null}</Dialog>
        </>
    );
}

const times = (periods: number[]) => periods.map((one) => ({ value: String(one), label: `Last ${one} days` }));

function HomeForm({ homes, periods }: { homes: Record<string, string>; periods: number[] }) {
    const list = Object.entries(homes);
    const form = useForm({ home: list[0]?.[0] ?? '', days: '30' });
    if (list.length === 0) return <p>You have no home on the site now.</p>;
    return <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post('/reports/home'); }}><ChooseField label="Home" choices={list.map(([value, label]) => homeChoice(value, label))} value={form.data.home} onChange={(value) => form.setData('home', value)} error={form.errors.home} /><SelectField label="Time" options={times(periods)} value={form.data.days} onChange={(event) => form.setData('days', event.target.value)} /><p className="text-ink-soft">It has no names of buyers, so you can give it to your seller.</p><Button type="submit" busy={form.processing}>Make the report</Button></form>;
}

function TeamForm({ periods }: { periods: number[] }) {
    const form = useForm({ days: '30' });
    return <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post('/reports/team'); }}><SelectField label="Time" options={times(periods)} value={form.data.days} onChange={(event) => form.setData('days', event.target.value)} /><p className="text-ink-soft">It has names and numbers of people, so it has no link. Print it, or save the PDF.</p><Button type="submit" busy={form.processing}>Make the report</Button></form>;
}

/** First the sales, so the agent can take out what is not alike. Then their own words. */
function PriceForm() {
    const [facts, setFacts] = useState(noFacts);
    const [asked, setAsked] = useState<Asked | null>(null);
    const [out, setOut] = useState<number[]>([]);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [name, setName] = useState('');
    const [words, setWords] = useState('');
    const wrong = usePage().props.errors as Record<string, string>;
    const ask = async (leftOut: number[]) => { setBusy(true); const answer = await sendForm<Asked>('/price-range', toBody(facts, leftOut)); setBusy(false); if (answer.ok) { setAsked(answer.answer); setErrors({}); } else setErrors(answer.errors); };
    const leave = (one: Used) => { const next = [...out, one.id]; setOut(next); void ask(next); };
    if (!asked?.answer) return <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); void ask([]); }}><FactsForm facts={facts} onChange={(next) => { setFacts(next); setAsked(null); }} errors={{ ...wrong, ...errors }} needsAddress />{asked?.problem && <Notice tone="warn">{asked.problem}</Notice>}{errors.form && <Notice tone="bad">{errors.form}</Notice>}<Button type="submit" busy={busy}>Find the sales</Button></form>;
    return (
        <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); router.post('/reports/price', { ...toBody(facts, out), for: name || null, words: words || null }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) }); }}>
            <p><span className="text-ink-soft">{facts.address}, {asked.place}</span><strong className="block text-2xl">{dollars(asked.answer.low)} to {dollars(asked.answer.high)}</strong></p>
            <ul className="max-h-64 overflow-y-auto rounded-card border border-line px-4">{asked.answer.sales.map((one) => <li key={one.id} className="flex items-center gap-3 border-t border-line py-2 first:border-0"><span className="min-w-0 flex-1"><strong className="font-semibold">{dollars(one.price)}</strong><span className="block truncate">{one.address}</span><span className="block text-sm text-ink-soft">{reasons(one.why)}</span></span><Button look="line" className="shrink-0 px-3.5" disabled={busy} aria-label={`Leave out ${one.address}`} onClick={() => leave(one)}>Leave out</Button></li>)}</ul>
            <TextField label="Who is it for?" maxLength={80} value={name} onChange={(event) => setName(event.target.value)} /><TextArea label="What do you think?" rows={3} maxLength={1500} placeholder="What you saw in the home, and why it matters" value={words} onChange={(event) => setWords(event.target.value)} />
            {wrong.suburb && <Notice tone="bad">{wrong.suburb}</Notice>}<div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => { setAsked(null); setOut([]); }}>Back</Button><Button type="submit" busy={busy}>Make the report</Button></div>
        </form>
    );
}
