import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Plus } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatDay, formatMoney, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';

type Person = { id: number; name: string; used: number; limit: number | null };
type Props = {
    packs: { id: number; name: string; credits: number; price: number | null }[];
    free: number; extra: number; freeEachMonth: number; used: number; renews: string; on: boolean; shared: boolean; mayManage: boolean; asked: boolean; myLimit: number | null;
    tasks: { label: string; cost: number; used: number }[]; days: { at: string; total: number }[]; people: Person[]; history: { id: number; at: string; what: string; who: string; credits: number }[];
};

export default function Credits({ free, extra, freeEachMonth, used, renews, on, shared, mayManage, asked, myLimit, tasks, days, people, history, packs }: Props) {
    const [buying, setBuying] = useState(false);
    const [paying, setPaying] = useState(false);
    const wrong = (usePage().props.errors as Record<string, string>).order;
    const [person, setPerson] = useState<Person | null>(null);
    const left = free + extra;
    return (
        <>
            <Head title="AI credits" />
            <PageTitle title="AI credits" actions={packs.length > 0 ? <Button onClick={() => setBuying(true)}><Plus size={19} aria-hidden />Buy credits</Button> : mayManage || !shared ? <Button disabled={asked} onClick={() => router.post('/ai-credits/more', {}, { preserveScroll: true })}><Plus size={19} aria-hidden />{asked ? 'We have your request' : 'Ask for more'}</Button> : undefined}>{shared ? 'Everyone in your agency shares these.' : 'Use them to write faster.'}</PageTitle>
            {!on && <div className="mb-4"><Notice>AI is not switched on yet. Your credits wait for you.</Notice></div>}
            {myLimit !== null && <div className="mb-4"><Notice>Your agency gives you up to {formatNumber(myLimit)} credits a month.</Notice></div>}
            <Dialog title="Buy credits" open={buying} onClose={() => setBuying(false)}><p className="mb-4 text-ink-soft">Bought credits never end. Your free ones are used first.</p>{wrong && <div className="mb-4"><Notice tone="bad">{wrong}</Notice></div>}<ul className="grid gap-2.5">{packs.map((one) => <li key={one.id}><Button look="line" className="w-full justify-between! px-4" disabled={paying} onClick={() => router.post('/ai-credits/buy', { pack: one.id }, { preserveScroll: true, preserveState: true, onStart: () => setPaying(true), onError: () => setPaying(false) })}><span>{formatNumber(one.credits)} credits</span><strong>{one.price === null ? '' : formatMoney(one.price)}</strong></Button></li>)}</ul></Dialog>
            <KpiGrid items={[
                { label: 'Left', value: formatNumber(left), note: left < 10 ? 'Running low' : 'Ready to use', tone: left < 10 ? 'warn' : 'good' },
                { label: 'Used this month', value: formatNumber(used), note: shared && !mayManage ? 'By you' : shared ? 'By your agency' : 'By you', tone: 'plain' },
                { label: 'Free each month', value: formatNumber(freeEachMonth), note: `Next on ${formatDay(renews)}`, tone: 'plain' },
                { label: 'Extra credits', value: formatNumber(extra), note: 'These never end', tone: 'plain' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.4fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Credits used" note="last 14 days"><ColumnChart title="Credits used each day" name="Credits" labels={days.map((day) => formatDay(day.at))} values={days.map((day) => day.total)} /></Card>
                    {people.length > 0 && <Card title="People"><DataTable caption="Credits by person" rows={people} rowKey={(one) => one.id} empty="" columns={[
                        { key: 'name', label: 'Name', cell: (one) => one.name }, { key: 'used', label: 'Used this month', right: true, cell: (one) => formatNumber(one.used) },
                        { key: 'limit', label: 'Monthly limit', cell: (one) => <Button look="line" className="px-3.5" aria-label={`Limit for ${one.name}`} onClick={() => setPerson(one)}>{one.limit === null ? 'No limit' : formatNumber(one.limit)}</Button> },
                    ]} /></Card>}
                    <Card title="History"><DataTable caption="History" rows={history} rowKey={(one) => one.id} empty={<Empty title="Nothing yet">Press Draft with AI on a listing to begin.</Empty>} columns={[
                        { key: 'what', label: 'What', cell: (one) => one.what }, { key: 'who', label: 'Who', cell: (one) => one.who }, { key: 'at', label: 'When', cell: (one) => formatDateTime(one.at) }, { key: 'credits', label: 'Credits', right: true, cell: (one) => one.credits > 0 ? `+${one.credits}` : String(one.credits) },
                    ]} /></Card>
                </div>
                <Card title="What AI can do"><ul>{tasks.map((one) => <li key={one.label} className="flex items-center justify-between gap-3 border-t border-line py-3 first:border-0 first:pt-0"><span><span className="block font-semibold">{one.label}</span><span className="text-ink-soft">Used {formatNumber(one.used)} times this month</span></span><span className="font-semibold whitespace-nowrap">{one.cost} {one.cost === 1 ? 'credit' : 'credits'}</span></li>)}</ul><p className="mt-3 text-ink-soft">You always check the words. AI never publishes or sends by itself. If it fails, no credit is used.</p></Card>
            </div>
            <Dialog title={person ? `Limit for ${person.name}` : ''} open={person !== null} onClose={() => setPerson(null)}>{person && <Limit key={person.id} person={person} done={() => setPerson(null)} />}</Dialog>
        </>
    );
}

function Limit({ person, done }: { person: Person; done: () => void }) {
    const form = useForm({ limit: person.limit === null ? '' : String(person.limit) });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/ai-credits/people/${person.id}`, { preserveScroll: true, onSuccess: done }); }}><TextField label="Most credits a month" help="Leave empty for no limit. 0 means no AI." inputMode="numeric" value={form.data.limit} onChange={(event) => form.setData('limit', event.target.value.replace(/\D/g, ''))} error={form.errors.limit} /><Button type="submit" busy={form.processing} className="w-full">Save</Button></form>;
}
