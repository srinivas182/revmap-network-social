import { Head, Link, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { clockDate } from '@/lib/clock';
import { formatMoney, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { SelectField, TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { TextArea } from '@/ui/text-area';
import { times } from './board';
import { stages, when, type Stage } from './parts';

type Row = { id: number; address: string; zone: string; stage: Stage; endsAt: string; count: number; best: number | null };
type Mine = { round: number; address: string; zone: string; status: string; stage: Stage; price: number; endsAt: string };
type Props = { sells: boolean; open: boolean; now: string; best: string[]; homes: Record<string, string>; rounds: Row[]; mine: Mine[] };

const mineWords = (one: Mine) => one.status === 'chosen' ? { label: 'The seller says yes', tone: 'good' as const } : one.status === 'back' ? { label: 'Taken back', tone: 'plain' as const } : one.status === 'out' ? { label: 'Ended', tone: 'plain' as const } : one.stage === 'takes' ? { label: 'The seller has it', tone: 'info' as const } : { label: one.stage === 'choosing' ? 'The seller chooses' : 'Another offer was chosen', tone: 'warn' as const };

export default function Offers({ sells, open, now, homes, best, rounds, mine }: Props) {
    const start = typeof window === 'undefined' ? null : new URLSearchParams(window.location.search).get('home');
    const [adding, setAdding] = useState(start !== null && start in homes);
    const live = rounds.filter((one) => ['takes', 'choosing', 'agreed'].includes(one.stage));
    const old = rounds.filter((one) => !['takes', 'choosing', 'agreed'].includes(one.stage));
    const offers = live.reduce((sum, one) => sum + one.count, 0);
    const list = (rows: Row[]) => <ul>{rows.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><div className="min-w-0 flex-1 basis-56"><Link href={`/offers/${one.id}`} className="inline-flex min-h-11 items-center font-semibold hover:underline">{one.address}</Link><p className="text-ink-soft">{one.count === 1 ? '1 offer' : `${formatNumber(one.count)} offers`}{one.best !== null && `, highest ${formatMoney(one.best)}`}. {one.stage === 'takes' ? 'Closes' : 'Closed'} {when(one.endsAt, one.zone)}</p></div><Badge tone={stages[one.stage].tone}>{stages[one.stage].label}</Badge><ButtonLink href={`/offers/${one.id}`} look={one.stage === 'choosing' && one.count > 0 ? 'action' : 'line'} className="max-sm:w-full sm:w-28">{one.stage === 'choosing' && one.count > 0 ? 'Choose' : 'Open'}</ButtonLink></li>)}</ul>;
    return (
        <>
            <Head title="Offers" />
            <PageTitle title="Offers" actions={sells && open ? <Button onClick={() => setAdding(true)} disabled={Object.keys(homes).length === 0}><Plus size={19} aria-hidden />Take offers</Button> : undefined}>{sells ? 'The same rules and the same time for every buyer.' : 'Every offer you made, and where it stands.'}</PageTitle>
            {!open && <div className="mb-4"><Notice>Offers are not open yet. SRE opens them after a lawyer has read the steps.</Notice></div>}
            {sells && <>
                <KpiGrid items={[{ label: 'Homes that take offers', value: formatNumber(live.filter((one) => one.stage === 'takes').length), note: 'Now', tone: 'plain' }, { label: 'Offers', value: formatNumber(offers), note: live.length === 1 ? 'For 1 home' : `For ${formatNumber(live.length)} homes`, tone: 'plain' }, { label: 'To choose', value: formatNumber(live.filter((one) => one.stage === 'choosing' && one.count > 0).length), note: 'Offers have closed', tone: live.some((one) => one.stage === 'choosing' && one.count > 0) ? 'warn' : 'good' }, { label: 'Contracts to sign', value: formatNumber(live.filter((one) => one.stage === 'agreed').length), note: 'The seller said yes', tone: 'plain' }]} />
                <div className="grid gap-4 lg:grid-cols-[1.7fr_1fr] lg:items-start lg:gap-5">
                    <div className="grid min-w-0 gap-4 lg:gap-5"><Card title="Now">{live.length === 0 ? <Empty title="No home takes offers now">Choose a home and a day. Buyers see it on its page at once.</Empty> : list(live)}</Card>{old.length > 0 && <Card title="Before">{list(old)}</Card>}</div>
                    <Card title="Offers for each home">{live.some((one) => one.count > 0) ? <RankBars items={live.filter((one) => one.count > 0).sort((a, b) => b.count - a.count).slice(0, 8).map((one) => ({ label: one.address.split(',')[0] ?? one.address, value: one.count }))} /> : <p className="text-ink-soft">Nothing yet.</p>}</Card>
                </div>
            </>}
            {(mine.length > 0 || !sells) && <div className={sells ? 'mt-4 lg:mt-5' : ''}><Card title={sells ? 'Offers I made myself' : undefined}>{mine.length === 0 ? <Empty title="You made no offers yet">When a home takes offers, you see Make an offer on its page.</Empty> : <ul>{mine.map((one) => { const words = mineWords(one); return <li key={one.round} className="flex flex-wrap items-center gap-3 border-t border-line py-3 first:border-0 first:pt-0 last:pb-0"><div className="min-w-0 flex-1 basis-56"><Link href={`/offers/${one.round}`} className="inline-flex min-h-11 items-center font-semibold hover:underline">{one.address}</Link><p className="text-ink-soft">{formatMoney(one.price)}. {one.stage === 'takes' ? 'Closes' : 'Closed'} {when(one.endsAt, one.zone)}</p></div><Badge tone={words.tone}>{words.label}</Badge><ButtonLink href={`/offers/${one.round}`} look="line" className="max-sm:w-full sm:w-28">Open</ButtonLink></li>; })}</ul>}</Card></div>}
            <Dialog title="Take offers for a home" open={adding} onClose={() => setAdding(false)}><SetUp homes={homes} best={best} first={start} now={now} /></Dialog>
        </>
    );
}

const conditions = [['finance', 'Loan is approved'], ['building', 'Building and pest check'], ['sale', 'Own home sells first']] as const;

/** Everything is filled in with the usual choice, so most agents change only the day. */
function SetUp({ homes, best, first, now }: { best: string[]; homes: Record<string, string>; first: string | null; now: string }) {
    const list = Object.entries(homes);
    const form = useForm<{ home: string; day: string; time: string; shows: string; late: string; early: string; id: string; deposit: string; days: string; conditions: string[]; note: string }>({ home: first !== null && first in homes ? first : list[0]?.[0] ?? '', day: clockDate(new Date(new Date(now).getTime() + 7 * 86_400_000).toISOString(), 'Australia/Melbourne'), time: '17:00', shows: 'count', late: '1', early: '1', id: '0', deposit: '10', days: '60', conditions: ['finance', 'building'], note: '' });
    const mayShow = best.some((state) => (homes[form.data.home] ?? '').includes(` ${state} `));
    const select = (key: 'shows' | 'late' | 'early' | 'id' | 'days' | 'time', label: string, options: [string, string][]) => <SelectField label={label} options={options.map(([value, words]) => ({ value, label: words }))} value={form.data[key]} onChange={(event) => form.setData(key, event.target.value)} error={form.errors[key]} />;
    return (
        <form className="grid grid-cols-1 gap-4" onSubmit={(event) => { event.preventDefault(); form.post('/offers'); }}>
            <SelectField label="Home" options={list.map(([value, label]) => ({ value, label }))} value={form.data.home} onChange={(event) => form.setData((all) => ({ ...all, home: event.target.value, shows: all.shows === 'best' ? 'count' : all.shows }))} error={form.errors.home} />
            <div className="grid grid-cols-2 gap-4"><TextField label="Closes on" type="date" required min={clockDate(now, 'Australia/Melbourne')} value={form.data.day} onChange={(event) => form.setData('day', event.target.value)} error={form.errors.day} />{select('time', 'At', times.map((one) => [one.value, one.label]))}</div>
            {select('shows', 'What buyers see of the others', [['count', 'How many offers there are'], ...(mayShow ? [['best', 'How many, and the highest price'] as [string, string]] : []), ['none', 'Nothing']])}
            {select('late', 'An offer in the last minutes', [['1', 'Gives everyone more time'], ['0', 'Changes nothing, it closes on time']])}
            {select('early', 'May the seller say yes before that day?', [['1', 'Yes'], ['0', 'No, everyone gets the full time']])}
            <div className="grid grid-cols-2 gap-4"><TextField label="Deposit (%)" required inputMode="numeric" value={form.data.deposit} onChange={(event) => form.setData('deposit', event.target.value.replace(/\D/g, '').slice(0, 2))} error={form.errors.deposit} />{select('days', 'Settle in', [30, 45, 60, 90, 120].map((one) => [String(one), `${one} days`]))}</div>
            <fieldset className="grid gap-2"><legend className="mb-2 font-medium">Conditions the seller takes</legend>{conditions.map(([key, label]) => <label key={key} className="flex min-h-11 cursor-pointer items-center gap-3"><input type="checkbox" checked={form.data.conditions.includes(key)} onChange={(event) => form.setData('conditions', event.target.checked ? [...form.data.conditions, key] : form.data.conditions.filter((one) => one !== key))} className="size-6 accent-action" />{label}</label>)}</fieldset>
            {select('id', 'ID with each offer', [['0', 'Not needed'], ['1', 'Buyers add a photo of their ID']])}
            <TextArea label="A note to every buyer" rows={2} maxLength={300} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} error={form.errors.note} />
            <p className="text-ink-soft">The rules cannot change after you open. You can only give more time, to everyone at once.</p>
            <Button type="submit" className="min-h-12" busy={form.processing}>Open for offers</Button>
        </form>
    );
}
