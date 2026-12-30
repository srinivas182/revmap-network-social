import { Head, Link, useForm } from '@inertiajs/react';
import { ChevronRight } from '@/ui/icons';
import { useState } from 'react';
import { formatDateTime, formatMoney, formatMonth, formatNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { ColumnChart } from '@/ui/charts';
import { KpiGrid } from '@/ui/kpi';
import { ReasonDialog } from '@/ui/reason-dialog';
import type { Tone } from '@/ui/tone';
import { stateTone } from './parts';

export type Told = { id: number; number: string; name: string; email: string | null; to: string; bankEnd: string; abn: string | null; gross: number; gst: number; held: number; net: number; status: string; label: string; reason: string | null; at: string; signs: { title: string; tone: Tone }[] };
export type BatchLine = { id: number; number: string; status: string; label: string; people: number; cents: number; at: string };
type Asked = Told & { isMine: boolean; from: string | null };
type Props = { missing: string[]; numbers: { asked: number; people: number; moving: number; paid: number; failed: number; held: number }; asked: Asked[]; batches: BatchLine[]; months: { at: string; net: number }[]; details: { id: number; name: string; kind: string; doubts: string[] }[]; year: number };

export default function AdminPayouts({ missing, numbers, asked, batches, months, details, year }: Props) {
    const able = asked.filter((one) => !one.from && !one.isMine);
    const form = useForm<{ ids: number[] }>({ ids: [] });
    const [soon, setSoon] = useState<Asked | null>(null);
    const [no, setNo] = useState<Asked | null>(null);
    const ids = form.data.ids.filter((id) => able.some((one) => one.id === id));
    const sum = able.filter((one) => ids.includes(one.id)).reduce((all, one) => all + one.net, 0);
    const all = able.length > 0 && ids.length === able.length;
    const flip = (id: number) => form.setData('ids', ids.includes(id) ? ids.filter((one) => one !== id) : [...ids, id]);
    return (
        <>
            <Head title="Payments" />
            <PageTitle title="Payments to members" actions={<a href={`/admin/payouts/table/${year}`} className="inline-flex min-h-11 items-center justify-center rounded-control border border-line-strong bg-surface px-5 font-semibold hover:bg-canvas">Table for the accountant</a>}>One person prepares, another agrees. Nobody can pay alone.</PageTitle>
            {missing.length > 0 && <div className="mb-4"><Notice tone="warn"><strong>No money can leave yet. Still needed:</strong><ul className="mt-1 list-disc pl-5">{missing.map((one) => <li key={one}>{one}</li>)}</ul></Notice></div>}
            <KpiGrid items={[
                { label: 'Waiting', value: formatMoney(numbers.asked), note: `${formatNumber(numbers.people)} ${numbers.people === 1 ? 'member' : 'members'}`, tone: numbers.people > 0 ? 'warn' : 'good' }, { label: 'On its way', value: formatMoney(numbers.moving), note: 'Prepared or at the bank', tone: 'plain' },
                { label: 'Paid', value: formatMoney(numbers.paid), note: numbers.failed > 0 ? `30 days, ${formatNumber(numbers.failed)} came back` : 'Last 30 days', tone: numbers.failed > 0 ? 'warn' : 'plain' }, { label: 'For the tax office', value: formatMoney(numbers.held), note: 'Held back since 1 July', tone: 'plain' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    <Card title="Waiting for payment">
                        {asked.length === 0 ? <Empty title="Nobody waits">When a member asks for money, it comes here.</Empty> : <form onSubmit={(event) => { event.preventDefault(); form.transform(() => ({ ids })); form.post('/admin/payouts/prepare'); }}>
                            {able.length > 1 && <label className="flex min-h-11 cursor-pointer items-center gap-3 border-b border-line pb-2 font-medium"><input type="checkbox" checked={all} onChange={() => form.setData('ids', all ? [] : able.map((one) => one.id))} className="size-6 accent-action" />Choose all</label>}
                            <ul>{asked.map((one) => <li key={one.id} className="flex items-start gap-3 border-t border-line py-3.5 first:border-0"><input type="checkbox" aria-label={`Pay ${one.name}`} disabled={!able.includes(one)} checked={ids.includes(one.id)} onChange={() => flip(one.id)} className="mt-1 size-6 shrink-0 accent-action disabled:opacity-40" /><div className="min-w-0 flex-1"><PersonLine one={one} />{(one.from || one.isMine) && <p className="text-ink-soft">{one.isMine ? 'This is you. Another person must prepare it.' : `New bank account. You can choose it from ${one.from && formatDateTime(one.from)}`}</p>}{one.from && !one.isMine && <button type="button" onClick={() => setSoon(one)} className="min-h-11 font-semibold text-action-dark hover:underline">I called them, pay without the wait</button>}</div><div className="text-right"><strong className="block text-lg">{formatMoney(one.net)}</strong>{!one.isMine && <button type="button" onClick={() => setNo(one)} className="min-h-11 font-medium text-action-dark hover:underline">Say no</button>}</div></li>)}</ul>
                            {asked.some((one) => one.from) && <p className="mt-2 rounded-control bg-canvas px-4 py-3 text-ink-soft">A new bank account waits a few days, so a thief who changed it gets nothing. Call the member, and you can pay sooner. The number of days stands in Modules and switches, under Payments to members.</p>}
                            {(form.errors as Record<string, string>).ids && <p role="alert" className="mt-2 font-medium text-bad">{(form.errors as Record<string, string>).ids}</p>}
                            <Button type="submit" className="mt-3 w-full" busy={form.processing} disabled={ids.length === 0}>{able.length === 0 ? 'Nobody can be paid yet' : ids.length === 0 ? 'Choose who to pay' : `Prepare ${ids.length} ${ids.length === 1 ? 'payment' : 'payments'}, ${formatMoney(sum)}`}</Button>
                        </form>}
                    </Card>
                    <Card title="Prepared and sent">{batches.length === 0 ? <p className="text-ink-soft">Nothing yet.</p> : <ul>{batches.map((one) => <li key={one.id} className="border-t border-line first:border-0"><Link href={`/admin/payouts/batches/${one.id}`} className="flex min-h-16 items-center gap-3 py-2.5 hover:bg-canvas"><span className="min-w-0 flex-1"><strong className="block font-semibold">{formatMoney(one.cents)}</strong><span className="block text-sm text-ink-soft">{one.number}, {one.people} {one.people === 1 ? 'payment' : 'payments'}, {formatDateTime(one.at)}</span></span><Badge tone={one.status === 'prepared' ? 'warn' : stateTone[one.status]}>{one.label}</Badge><ChevronRight size={20} aria-hidden className="shrink-0 text-ink-soft" /></Link></li>)}</ul>}</Card>
                </div>
                <div className="grid min-w-0 gap-4 lg:gap-5">
                    {details.length > 0 && <Card title="Details to check"><ul>{details.map((one) => <li key={one.id} className="border-t border-line first:border-0"><Link href={`/admin/payouts/people/${one.id}`} className="flex min-h-16 items-center gap-3 py-2.5 hover:bg-canvas"><span className="min-w-0 flex-1"><strong className="block font-semibold">{one.name}</strong><span className="block text-sm text-ink-soft">{one.doubts.join(' ')}</span></span><ChevronRight size={20} aria-hidden className="shrink-0 text-ink-soft" /></Link></li>)}</ul></Card>}
                    <Card title="Paid each month" note="in dollars"><ColumnChart title="Paid each month" name="Dollars" labels={months.map((one) => formatMonth(one.at))} values={months.map((one) => Math.max(0, Math.round(one.net / 100)))} /></Card>
                    <ButtonLink href="/admin/ledger" look="line" className="w-full">Open the ledger</ButtonLink>
                </div>
            </div>
            <ReasonDialog title={soon ? 'Pay without the wait' : null} text={soon ? `Call ${soon.name} on the number you know, and ask if the account ending in ${soon.bankEnd} is theirs. Then this payment need not wait. Another person still agrees.` : ''} action={`/admin/payouts/${soon?.id}/now`} onClose={() => setSoon(null)} />
            <ReasonDialog title={no ? `Do not pay ${no.name}` : null} text="The money goes back to their wallet, and they read your reason." action={`/admin/payouts/${no?.id}/refuse`} danger onClose={() => setNo(null)} />
        </>
    );
}

export function PersonLine({ one }: { one: Told }) {
    return <><strong className="block font-semibold">{one.name}</strong><span className="block text-ink-soft wrap-anywhere">To {one.to}, account ending in {one.bankEnd}</span>{(one.held > 0 || one.gst > 0) && <span className="block text-ink-soft">{formatMoney(one.gross)} earned{one.held > 0 ? `, ${formatMoney(one.held)} held back` : ''}{one.gst > 0 ? `, ${formatMoney(one.gst)} GST on top` : ''}</span>}{one.signs.length > 0 && <span className="mt-1.5 flex flex-wrap gap-1.5">{one.signs.map((sign) => <Badge key={sign.title} tone={sign.tone}>{sign.title}</Badge>)}</span>}</>;
}
