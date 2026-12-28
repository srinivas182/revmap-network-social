import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatDay } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { RankBars } from '@/ui/charts';
import { Dialog } from '@/ui/dialog';
import { TextField } from '@/ui/field';

type Band = { over: number; base: number; per: number; whole?: boolean };
type Rate = { id: number; state: string; name: string; kind: string; bands: Band[]; source: string; checked: string; by: string | null; late: boolean };

export default function DutyRates({ rates, examples }: { rates: Rate[]; examples: { state: string; sum: number }[] }) {
    const [open, setOpen] = useState<Rate | null>(null);
    const late = rates.filter((one) => one.late).length;
    return (
        <>
            <Head title="Stamp duty" />
            <PageTitle title="Stamp duty">The tables behind the calculator. States often change them on 1 July, and then each one comes into To decide.</PageTitle>
            {late > 0 && <div className="mb-4"><Notice tone="warn">{late === 1 ? 'One table is' : `${late} tables are`} from before the last 1 July. Open the official page, compare, and save.</Notice></div>}
            <div className="grid gap-4 lg:grid-cols-[1.6fr_1fr] lg:items-start lg:gap-5">
                <Card title="Tables"><ul>{rates.map((one) => <li key={one.id} className="flex flex-wrap items-center gap-3 border-t border-line py-3.5 first:border-0 first:pt-0"><div className="min-w-0 flex-1"><p className="font-semibold">{one.name}</p><p className="text-ink-soft">{one.kind === 'live' ? 'A home to live in' : 'Every buyer'}, {one.bands.length} rows. Checked {formatDay(one.checked)}{one.by ? ` by ${one.by}` : ''}</p></div>{one.late ? <Badge tone="warn">Check it</Badge> : <Badge tone="good">Right</Badge>}<Button look="line" onClick={() => setOpen(one)} className="w-24">Open</Button></li>)}</ul></Card>
                <Card title="On $750,000" note="to rent out"><RankBars items={[...examples].sort((a, b) => b.sum - a.sum).map((one) => ({ label: one.state, value: one.sum }))} unit="$" /><p className="mt-3 text-ink-soft">The Territory uses a formula up to $525,000. It is in the code, like the rules for first homes. Tell us when those change.</p></Card>
            </div>
            <Dialog wide title={open ? `${open.name}, ${open.kind === 'live' ? 'to live in' : 'every buyer'}` : ''} open={open !== null} onClose={() => setOpen(null)}>{open && <Edit key={open.id} rate={open} done={() => setOpen(null)} />}</Dialog>
        </>
    );
}

function Edit({ rate, done }: { rate: Rate; done: () => void }) {
    const form = useForm<{ bands: { over: string; base: string; per: string; whole: boolean }[]; source: string }>({ bands: rate.bands.map((one) => ({ over: String(one.over), base: String(one.base), per: String(one.per), whole: one.whole ?? false })), source: rate.source });
    const set = (at: number, key: 'over' | 'base' | 'per' | 'whole', value: string | boolean) => form.setData('bands', form.data.bands.map((one, index) => (index === at ? { ...one, [key]: value } : one)));
    const box = 'min-h-11 w-full rounded-control border border-line-strong px-2.5 text-right tabular-nums';
    return (
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.put(`/admin/duty/${rate.id}`, { preserveScroll: true, onSuccess: done }); }}>
            <a href={rate.source} target="_blank" rel="noopener" className="inline-flex min-h-11 items-center font-medium text-action-dark underline">Open the official page</a>
            <table className="w-full"><thead><tr className="text-left text-sm text-ink-soft"><th className="pb-1.5 font-medium">Over ($)</th><th className="pb-1.5 font-medium">Sum ($)</th><th className="pb-1.5 font-medium">For each $100</th><th className="pb-1.5 font-medium">Whole price</th></tr></thead><tbody>{form.data.bands.map((one, at) => <tr key={at} className="*:py-1 *:pr-2"><td><input aria-label={`Row ${at + 1}, over`} inputMode="numeric" value={one.over} onChange={(event) => set(at, 'over', event.target.value)} className={box} /></td><td><input aria-label={`Row ${at + 1}, sum`} inputMode="decimal" value={one.base} onChange={(event) => set(at, 'base', event.target.value)} className={box} /></td><td><input aria-label={`Row ${at + 1}, for each hundred`} inputMode="decimal" value={one.per} onChange={(event) => set(at, 'per', event.target.value)} className={box} /></td><td className="text-center"><input type="checkbox" aria-label={`Row ${at + 1}, counts the whole price`} checked={one.whole} onChange={(event) => set(at, 'whole', event.target.checked)} className="size-5 accent-action" /></td></tr>)}</tbody></table>
            <div className="grid grid-cols-2 gap-2.5"><Button look="line" onClick={() => form.setData('bands', [...form.data.bands, { over: '', base: '', per: '', whole: false }])}>Add a row</Button><Button look="line" disabled={form.data.bands.length < 2} onClick={() => form.setData('bands', form.data.bands.slice(0, -1))}>Remove the last</Button></div>
            <TextField required label="Official page" value={form.data.source} onChange={(event) => form.setData('source', event.target.value)} error={form.errors.source} />
            {Object.keys(form.errors).length > 0 && <p role="alert" className="font-medium text-bad">{Object.values(form.errors)[0]}</p>}
            <Button type="submit" busy={form.processing} className="w-full">Save, checked today</Button>
        </form>
    );
}
