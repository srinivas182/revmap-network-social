import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Megaphone, Plus } from 'lucide-react';
import { formatDay, formatMoney, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart, LineChart } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { FileField } from '@/ui/file-field';
import { TextArea } from '@/ui/text-area';
import { TextField, Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import type { Tone } from '@/ui/tone';

type Row = { id: number; business: string; title: string; words: string | null; spot: string; postcode: string; state: string; starts: string; ends: string; reason: string | null; daysLeft: number | null; picture: string | null; views: number; clicks: number; visits: number; paid: number | null; mayEdit: boolean; isChecking: boolean; needsLicence: boolean; edit: { title: string; words: string | null; website: string | null; phone: string | null; licence: string | null }; quoteOnly: boolean; hasSite: boolean; back: { leads: number; won: number; value: number; used: number } | null };
type Results = { total: { paid: number; used: number; leads: number; won: number; value: number; answered: number }; weeks: { at: string; total: number }[] };
type Props = { results: Results | null; open: boolean; approved: boolean; adverts: Row[]; days: { at: string; views: number; clicks: number; visits: number }[]; waits: { id: number; postcode: string; spot: string; told: boolean }[] };
const states: Record<string, [Tone, string]> = { resting: ['warn', 'Stopped by you'], live: ['good', 'Showing'], paused: ['warn', 'Paused by SRE'], planned: ['info', 'Starts soon'], ended: ['plain', 'Ended'], waiting: ['info', 'We are checking it'], refused: ['bad', 'Not approved'], unpaid: ['warn', 'Not paid'] };

export default function Mine({ results, open, approved, adverts, days, waits }: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    const sum = (key: 'views' | 'clicks' | 'visits') => days.reduce((all, one) => all + one[key], 0);
    const live = adverts.filter((one) => one.state === 'live');
    return (
        <>
            <Head title="My adverts" />
            <PageTitle title="My adverts" actions={<ButtonLink href="/my-adverts/new"><Plus size={19} aria-hidden />New advert</ButtonLink>}>Your business, on the pages of homes near you.</PageTitle>
            {!approved && <div className="mb-4"><Notice tone="warn">You can buy an advert once your ABN is checked. See My checks.</Notice></div>}
            {approved && !open && <div className="mb-4"><Notice>Buying opens soon. You can look at the spots now.</Notice></div>}
            {errors.order && <div className="mb-4"><Notice tone="bad">{errors.order}</Notice></div>}
            {adverts.length === 0 ? <Card><div className="flex flex-col items-center py-6 text-center"><span aria-hidden className="grid size-16 place-items-center rounded-pill bg-action-soft text-action-dark"><Megaphone size={30} /></span><h2 className="mt-4 text-xl font-bold">Reach people who are moving nearby</h2><p className="mt-1 max-w-md text-ink-soft">Choose a postcode, pick a spot and write two lines. We check it, then it shows on homes there.</p><ButtonLink href="/my-adverts/new" className="mt-5">Make my first advert</ButtonLink></div></Card> : <>
                {results && <Back results={results} adverts={adverts} />}
                <KpiGrid items={[
                    { label: 'Showing now', value: formatNumber(live.length), note: live.length ? `In ${new Set(live.map((one) => one.postcode)).size} ${new Set(live.map((one) => one.postcode)).size === 1 ? 'postcode' : 'postcodes'}` : 'None', tone: live.length ? 'good' : 'plain' },
                    { label: 'Seen', value: formatNumber(sum('views')), note: 'Last 30 days', tone: 'plain', trend: days.map((one) => one.views) },
                    { label: 'Opened', value: formatNumber(sum('clicks')), note: sum('views') ? `${((sum('clicks') * 100) / sum('views')).toFixed(1)} of 100 who saw it` : 'Last 30 days', tone: 'plain', trend: days.map((one) => one.clicks) },
                    { label: 'Went to your website', value: formatNumber(sum('visits')), note: 'Last 30 days', tone: 'plain', trend: days.map((one) => one.visits) },
                ]} />
                <div className="grid gap-4 xl:grid-cols-[1.5fr_1fr] xl:items-start xl:gap-5">
                    <section aria-label="Adverts" className="grid gap-3.5">{adverts.map((one) => <One key={one.id} one={one} open={open} />)}</section>
                    <div className="grid gap-4 xl:gap-5">
                        <Card title="Opened and visited" note="last 30 days"><LineChart title="Opened and visited each day" height={210} labels={days.map((one) => formatDay(one.at))} series={[{ name: 'Opened', values: days.map((one) => one.clicks) }, { name: 'Went to your website', values: days.map((one) => one.visits) }]} /></Card>
                        <Waits waits={waits} />
                    </div>
                </div>
            </>}
            {adverts.length === 0 && waits.length > 0 && <div className="mt-4"><Waits waits={waits} /></div>}
        </>
    );
}

/** Money first: what it cost, who came, and what came back. */
function Back({ results, adverts }: { results: Results; adverts: Row[] }) {
    const { paid, used, leads, won, value, answered } = results.total;
    const each = leads > 0 ? Math.round(used / leads) : null;
    const times = used > 0 && value > 0 ? (value * 100) / used : null;
    const rows = adverts.filter((one) => one.back && (one.back.leads > 0 || one.back.used > 0)).sort((a, b) => (b.back?.leads ?? 0) - (a.back?.leads ?? 0));
    return (
        <>
            <KpiGrid items={[
                { label: 'Spent so far', value: formatMoney(used), note: `Of ${formatMoney(paid)} paid`, tone: 'plain' },
                { label: 'Leads', value: formatNumber(leads), note: leads > answered ? `${leads - answered} not answered` : leads ? 'All answered' : 'None yet', tone: leads > answered ? 'bad' : leads ? 'good' : 'plain', href: '/leads', trend: results.weeks.map((one) => one.total) },
                { label: 'Cost of one lead', value: each === null ? 'None yet' : formatMoney(each), note: 'Spent, for each lead', tone: 'plain' },
                { label: 'Jobs won', value: formatNumber(won), note: leads ? `${Math.round((won * 100) / leads)} of 100 leads` : 'Mark them in Leads', tone: won ? 'good' : 'plain', href: '/leads' },
                { label: 'Came back', value: `$${formatNumber(value)}`, note: times === null ? 'Add the value when you win' : `$${times >= 10 ? Math.round(times) : times.toFixed(1)} for each $1`, tone: value * 100 > used && value > 0 ? 'good' : 'plain' },
            ]} />
            {rows.length > 0 && <div className="mb-5 grid gap-4 xl:grid-cols-[1.5fr_1fr] xl:items-start xl:gap-5">
                <Card title="What each advert brings"><DataTable caption="Each advert, what it cost and what came back" rows={rows} rowKey={(one) => one.id} empty={null} columns={[
                    { key: 'advert', label: 'Advert', cell: (one) => <><strong className="block">{one.postcode}, {one.spot}</strong><span className="text-ink-soft">{one.title}</span></> },
                    { key: 'spent', label: 'Spent', right: true, cell: (one) => formatMoney(one.back?.used ?? 0) }, { key: 'leads', label: 'Leads', right: true, cell: (one) => formatNumber(one.back?.leads ?? 0) },
                    { key: 'each', label: 'For one lead', right: true, cell: (one) => (one.back?.leads ? formatMoney(Math.round(one.back.used / one.back.leads)) : '–') }, { key: 'won', label: 'Won', right: true, cell: (one) => formatNumber(one.back?.won ?? 0) },
                    { key: 'value', label: 'Came back', right: true, cell: (one) => (one.back?.value ? `$${formatNumber(one.back.value)}` : '–') },
                ]} /></Card>
                <Card title="Leads by week" note="last 8 weeks"><ColumnChart title="Leads by week" name="Leads" height={190} labels={results.weeks.map((one) => formatDay(one.at))} values={results.weeks.map((one) => one.total)} /></Card>
            </div>}
        </>
    );
}

function One({ one, open }: { one: Row; open: boolean }) {
    const [tone, word] = states[one.state] ?? ['plain', one.state];
    const soon = one.daysLeft !== null && one.daysLeft <= 14;
    const [editing, setEditing] = useState(false);
    return (
        <Card>
            <div className="flex gap-4">
                {one.picture && <img src={one.picture} alt="" width="112" height="112" className="size-20 shrink-0 rounded-control object-cover sm:size-28" />}
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-2"><Badge tone={tone}>{word}</Badge>{soon && <span className="font-semibold text-warn">{one.daysLeft === 1 ? 'Last day' : `${one.daysLeft} days left`}</span>}</div>
                    <h2 className="mt-1.5 text-lg font-bold wrap-anywhere">{one.title}</h2>
                    <p className="text-ink-soft">{one.business}</p>
                    <p className="mt-1">{one.postcode}, {one.spot}. {formatDay(one.starts)} to {formatDay(one.ends)}</p>
                </div>
            </div>
            {one.isChecking && <div className="mt-3"><Notice>We are checking your change. This one shows until then.</Notice></div>}
            {one.state === 'resting' && <div className="mt-3"><Notice tone="warn">Not showing. Your place stays yours, and the days go on.</Notice></div>}
            {one.reason && <div className="mt-3"><Notice tone="warn">{one.reason}</Notice></div>}
            {one.views > 0 && <dl className="mt-4 grid grid-cols-3 gap-2 border-t border-line pt-3">{([['Seen', one.views], ['Opened', one.clicks], ['Website', one.visits]] as const).map(([label, value]) => <div key={label}><dt className="text-ink-soft">{label}</dt><dd className="text-xl font-bold">{formatNumber(value)}</dd></div>)}</dl>}
            {one.back && one.hasSite && ['live', 'planned', 'waiting', 'resting'].includes(one.state) && <div className="mt-3 flex items-center justify-between gap-3 border-t border-line pt-2"><span><span className="block font-medium">Ask for a quote only</span><span className="text-sm text-ink-soft">{one.quoteOnly ? 'Your website is not offered' : 'People can choose your website too'}</span></span><Toggle on={one.quoteOnly} label={`Quote only for ${one.postcode}, ${one.spot}`} onChange={(only) => router.put(`/my-adverts/${one.id}/quote`, { only }, { preserveScroll: true })} /></div>}
            <div className="mt-4 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:*:min-w-36">
                {one.state === 'unpaid' && <Button disabled={!open} onClick={() => router.post(`/my-adverts/${one.id}/pay`, {}, { preserveScroll: true })}>Pay and send</Button>}
                {one.state === 'resting' && <Button onClick={() => router.put(`/my-adverts/${one.id}/rest`, { on: false }, { preserveScroll: true })}>Show it again</Button>}
                {['live', 'planned', 'resting'].includes(one.state) && <ButtonLink look={soon ? 'action' : 'line'} href={`/my-adverts/new?again=${one.id}`}>Keep it longer</ButtonLink>}
                {['ended', 'refused', 'unpaid', 'paused'].includes(one.state) && <ButtonLink look="line" href={`/my-adverts/new?again=${one.id}`}>Use again</ButtonLink>}
                {one.mayEdit && <Button look="line" onClick={() => setEditing(true)}>Change it</Button>}
                {one.state === 'live' && <Button look="line" onClick={() => router.put(`/my-adverts/${one.id}/rest`, { on: true }, { preserveScroll: true })}>Stop for now</Button>}
            </div>
            <Dialog title="Change your advert" open={editing} onClose={() => setEditing(false)}><Edit one={one} done={() => setEditing(false)} /></Dialog>
        </Card>
    );
}

function Edit({ one, done }: { one: Row; done: () => void }) {
    const form = useForm<{ title: string; words: string; website: string; phone: string; licence: string; picture: File | null }>({ title: one.edit.title, words: one.edit.words ?? '', website: one.edit.website ?? '', phone: one.edit.phone ?? '', licence: one.edit.licence ?? '', picture: null });
    const text = (key: 'title' | 'words' | 'website' | 'phone' | 'licence') => ({ value: form.data[key], error: form.errors[key], onChange: (event: { target: { value: string } }) => form.setData(key, event.target.value) });
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(`/my-adverts/${one.id}/change`, { preserveScroll: true, onSuccess: done }); }}>
            <TextField label="Headline" required maxLength={80} {...text('title')} />
            <TextArea label="One line about you" rows={3} maxLength={160} {...text('words')} />
            <TextField label="Phone" type="tel" {...text('phone')} /><TextField label="Website" type="url" placeholder="https://" {...text('website')} />
            {one.needsLicence && <TextField label="Licence number" required maxLength={40} {...text('licence')} />}
            <FileField label="New picture" help="Leave it empty to keep the one you have." accept="image/jpeg,image/png,image/webp" file={form.data.picture} onChange={(file) => form.setData('picture', file)} error={form.errors.picture} />
            {one.state !== 'waiting' && <p className="text-ink-soft">SRE reads it first. Until then, your advert shows as it is now.</p>}
            <Button type="submit" busy={form.processing} className="w-full">Save</Button>
        </form>
    );
}

function Waits({ waits }: { waits: Props['waits'] }) {
    return <Card title="Waiting for a place">{waits.length === 0 ? <Empty title="No lists">When a spot is full, you can wait for it here.</Empty> : <ul>{waits.map((one) => <li key={one.id} className="flex items-center justify-between gap-3 border-t border-line py-2 first:border-0"><span><strong>{one.postcode}</strong>, {one.spot}{one.told && <span className="block text-good">A place is free now</span>}</span><Button look="line" className="px-3.5" aria-label={`Leave the list for ${one.postcode}, ${one.spot}`} onClick={() => router.delete(`/my-adverts/waits/${one.id}`, { preserveScroll: true })}>Leave</Button></li>)}</ul>}</Card>;
}
