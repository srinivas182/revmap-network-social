import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime, formatMoney, formatNumber } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Empty, Notice, PageTitle } from '@/ui/card';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';
import { TrendingUp } from '@/ui/icons';
import { KpiGrid } from '@/ui/kpi';

type Part = { level: number; name: string | null; share: string; cents: number };
type Bonus = { id: number; place: string; agent: string | null; price: number; rate: string; amount: number; divided: number; status: string; readyAt: string | null; at: string; parts: Part[] };
type Props = { kind: 'seller' | 'tenant' | 'tenant-commercial'; on: boolean; pays: boolean; levels: number[]; least: number; waitDays: number; gst: boolean; states: Record<string, string>; sums: { open: number; owed: number; paid: number; given: number }; bonuses: Bonus[] };
const tone = (status: string) => ({ billed: 'warn', paid: 'good', waiting: 'info' }[status] ?? 'plain') as 'warn' | 'good' | 'info' | 'plain';
const toWhole = (text: string) => Math.round(Number(text.replace(',', '.')) * 100);
const isPercent = (text: string) => /^\d{1,3}([.,]\d{1,2})?$/.test(text.trim());

/** The levels of the seller bonus and of the tenant bonus: set them, try them with a sold price, and see what each sold home brought. */
export default function SellerBonus({ kind, on, pays, levels, least, waitDays, gst, states, sums, bonuses }: Props) {
    const isSale = kind === 'seller';
    const title = isSale ? 'SRB distribution' : 'TRB distribution';
    const name = isSale ? 'Seller Referral Bonus' : 'Tenant Referral Bonus';
    const address = isSale ? '/admin/seller-bonus' : `/admin/tenant-bonus${kind === 'tenant' ? '' : '?for=commercial'}`;
    const [shares, setShares] = useState(levels.map((one) => String(one / 100)));
    const [lowest, setLowest] = useState(String(isSale ? least / 100 : least));
    const [price, setPrice] = useState('900000');
    const [open, setOpen] = useState<Bonus | null>(null);
    const [wrong, setWrong] = useState(false);
    const form = useForm<{ levels: number[]; least: number }>({ levels, least });
    const errors = form.errors as Record<string, string | undefined>;
    const sum = shares.reduce((all, one) => all + (isPercent(one) ? toWhole(one) : 0), 0);
    const isFee = (text: string) => (isSale ? isPercent(text) : /^\d{1,5}$/.test(text.trim()));
    const fee = !isFee(lowest) ? 0 : isSale ? Math.round((Number(price.replace(/\D/g, '')) * toWhole(lowest)) / 100) : Number(lowest) * 100;
    const net = gst ? fee - Math.round(fee / 11) : fee;
    const part = (text: string) => Math.floor((net * (isPercent(text) ? toWhole(text) : 0)) / 10000);
    const given = shares.reduce((all, one) => all + part(one), 0);
    const save = () => {
        const ready = shares.every(isPercent) && isFee(lowest);
        setWrong(!ready);
        form.transform(() => ({ levels: shares.map(toWhole), least: isSale ? toWhole(lowest) : Number(lowest) }));
        if (ready) form.put(address, { preserveScroll: true });
    };
    return (
        <>
            <Head title={title} />
            <PageTitle title={title}>{isSale ? `${name}. When the home of a referred seller is sold, the agent gets an invoice. What they pay is divided over the levels.` : `${name}. When a referred tenant moves in, the agent gets an invoice. What they pay is divided over the levels.`}</PageTitle>
            {!isSale && <nav aria-label="Kind of property" className="mb-4 flex w-max gap-1.5 rounded-control bg-surface p-1.5 shadow-[0_1px_2px_#1018260a,0_6px_20px_#1018260d]">{([['tenant', 'Residential', '/admin/tenant-bonus'], ['tenant-commercial', 'Commercial', '/admin/tenant-bonus?for=commercial']] as const).map(([key, label, href]) => <Link key={key} href={href} aria-current={kind === key ? 'page' : undefined} className="flex min-h-11 items-center rounded-lg px-5 font-medium text-ink-soft hover:bg-canvas aria-[current]:bg-action aria-[current]:font-semibold aria-[current]:text-white">{label}</Link>)}</nav>}
            <div className="mb-4 grid gap-2.5">
                <Notice tone="warn">These percentages are only for testing. Before real members use this, the lawyer and Wes must say yes.</Notice>
                {!on && <Notice tone="info">The switch “{isSale ? 'Seller bonus' : 'Tenant bonus'}” is Off, so agents are not asked for a fee. <Link href="/admin/modules" className="font-semibold underline">Open switches</Link></Notice>}
                {!pays && <Notice tone="info">The switch “Seller and tenant bonus in wallets” is Off: people see their part, and no money comes into a wallet.</Notice>}
            </div>
            <KpiGrid items={[
                { label: 'Not paid yet', value: formatNumber(sums.open), note: `${formatMoney(sums.owed)} on invoices`, tone: sums.open > 0 ? 'warn' : 'plain' }, { label: 'Agents paid', value: formatMoney(sums.paid), note: gst ? 'Without GST' : 'All together', tone: 'good' },
                { label: 'For members', value: formatMoney(sums.given), note: 'Over the levels', tone: 'plain' }, { label: 'For SRE', value: formatMoney(sums.paid - sums.given), note: 'What is left', tone: 'plain' },
            ]} />
            <div className="grid gap-4 *:min-w-0 xl:grid-cols-[1.3fr_1fr] xl:items-start xl:gap-5">
                <Card title="Total bonus distribution" note={`${sum / 100}% for members`}>
                    <div className="mb-4"><div className="mb-1.5 flex justify-between gap-3 font-semibold"><span>Admin fee, for SRE</span><span className="tabular-nums">{Math.max(0, 100 - sum / 100)}%</span></div><div aria-hidden className="flex h-3 gap-0.5 overflow-hidden rounded-pill"><span className="bg-action" style={{ width: `${Math.max(0, 100 - sum / 100)}%` }} /><span className="flex-1 bg-good" /></div><p className="mt-2 text-ink-soft">The Socialiser sent the {isSale ? 'seller' : 'tenant'}. Level 1 invited the Socialiser, level 2 invited level 1, and so on. A level with nobody stays with SRE.</p></div>
                    <div className="mb-3 grid gap-3 sm:grid-cols-2"><TextField required label={isSale ? 'Lowest fee, % of the sold price' : 'Lowest fee, $ with GST'} inputMode="decimal" value={lowest} onChange={(event) => setLowest(event.target.value)} error={errors.least} />{isSale && <TextField label="Try it: sold price, $" inputMode="numeric" value={price} onChange={(event) => setPrice(event.target.value)} />}</div>
                    <ol className="grid gap-2">{shares.map((one, at) => <li key={at} className="grid grid-cols-[1fr_6.5rem_5.5rem] items-center gap-3"><label htmlFor={`level-${at + 1}`} className="font-medium">{at === 0 ? 'Socialiser bonus' : `Level ${at} bonus`}<span className="block text-sm font-normal text-ink-soft">{at === 0 ? `Sent the ${isSale ? 'seller' : 'tenant'}` : at === 1 ? 'Invited the Socialiser' : `Invited level ${at - 1}`}</span></label>
                        <span className="relative"><input id={`level-${at + 1}`} inputMode="decimal" value={one} aria-invalid={wrong && !isPercent(one)} onChange={(event) => setShares(shares.map((old, index) => (index === at ? event.target.value : old)))} className="min-h-11 w-full rounded-control border border-line bg-surface py-2 pr-8 pl-3 text-right aria-invalid:border-bad" /><span aria-hidden className="absolute top-1/2 right-3 -translate-y-1/2 text-ink-soft">%</span></span><span className="text-right font-semibold tabular-nums">{formatMoney(part(one))}</span></li>)}</ol>
                    <dl className="mt-4 grid gap-1.5 border-t border-line pt-3">{[['Invoice for the agent', fee], ...(gst ? [['GST, 10% by law', fee - net] as const, ['Without GST', net] as const] : []), ['For members', given], ['For SRE', net - given]].map(([label, cents]) => <div key={label} className="flex justify-between gap-3"><dt className="text-ink-soft">{label}</dt><dd className="font-semibold tabular-nums">{formatMoney(Number(cents))}</dd></div>)}</dl>
                    {(errors.levels || sum > 10000 || wrong) && <p role="alert" className="mt-3 font-medium text-bad">{sum > 10000 ? `Together they are ${sum / 100}%. More than 100% cannot be divided.` : wrong ? 'Write numbers such as 12 or 0.25.' : errors.levels}</p>}
                    <Button className="mt-4 w-full" busy={form.processing} onClick={save}>Save</Button>
                </Card>
                <Card title="How it goes">{gst && <p className="mb-3 rounded-control bg-canvas px-3.5 py-2.5"><strong className="font-semibold">GST:</strong> the invoice has 10% GST in it, which is one eleventh of what the agent pays. SRE sends it to the tax office. The levels divide what is left.</p>}<ol className="list-decimal space-y-2 pl-5">{isSale ? <><li>A member sends a seller or an investor to SRE.</li><li>SRE offers them to an agent. The agent sees the lowest fee, may write a higher one, and says yes.</li><li>The home is sold. The agent gets an invoice, to pay in 14 days.</li></> : <><li>A member sends a tenant to an agent.</li><li>The agent sees the lowest fee, may write a higher one, and accepts.</li><li>The tenant moves in, and the agent puts the lead on the last stage. The agent gets an invoice, to pay in 14 days.</li></>}<li>The invoice is paid. Now it is divided over the levels.</li><li>After {waitDays} days it is ready.</li></ol><p className="mt-3 text-ink-soft">Nobody earns for bringing members. Only {isSale ? 'a sold home' : 'a tenant who moved in'} brings something.</p></Card>
            </div>
            <Card title={isSale ? 'Each sold home' : 'Each tenant'} note={bonuses.length > 0 ? String(bonuses.length) : undefined} className="mt-4 xl:mt-5"><DataTable caption={title} rows={bonuses} rowKey={(one) => one.id} empty={<Empty title="None yet" icon={TrendingUp}>{isSale ? 'When the home of a referred seller is sold, it comes here.' : 'When a referred tenant moves in, it comes here.'}</Empty>} columns={[
                { key: 'place', label: isSale ? 'Home' : 'Tenant', cell: (one) => <button type="button" onClick={() => setOpen(one)} className="min-h-11 text-left font-semibold text-action-dark hover:underline">{one.place}<span className="block text-sm font-normal text-ink-soft">{formatDateTime(one.at)}</span></button> },
                { key: 'agent', label: 'Agent', cell: (one) => one.agent }, ...(isSale ? [{ key: 'price', label: 'Sold for', right: true, cell: (one: Bonus) => (one.price > 0 ? formatMoney(one.price * 100) : 'Not written yet') }, { key: 'rate', label: 'Fee', right: true, cell: (one: Bonus) => one.rate }] : []), { key: 'amount', label: 'Invoice', right: true, cell: (one) => formatMoney(one.amount) }, { key: 'status', label: 'State', cell: (one) => <Badge tone={tone(one.status)}>{states[one.status]}</Badge> },
            ]} /></Card>
            <Dialog title={open?.place ?? ''} open={open !== null} onClose={() => setOpen(null)}>{open && (open.price === 0 ? <p>The agent has not written what the home was sold for. Ask {open.agent} to add it to the listing. Then the invoice goes out by itself.</p> : open.parts.length === 0 ? <p>It is divided when the agent has paid the invoice of {formatMoney(open.amount)}.</p> : <><p className="mb-3">{formatMoney(open.divided)} came in{gst && ' without GST'}.{open.readyAt && ` Ready ${formatDateTime(open.readyAt)}.`}</p><ol>{open.parts.map((one) => <li key={one.level} className="flex items-center justify-between gap-3 border-t border-line py-2.5"><span>{one.level === 1 ? 'Socialiser' : `Level ${one.level - 1}`}, {one.share}<span className="block text-sm text-ink-soft">{one.name ?? 'Nobody, stays with SRE'}</span></span><strong className="tabular-nums">{formatMoney(one.cents)}</strong></li>)}</ol></>)}</Dialog>
        </>
    );
}
