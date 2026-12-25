import { Head, Link, router } from '@inertiajs/react';
import { CircleAlert, CircleCheck, Download } from 'lucide-react';
import { useState } from 'react';
import { formatDateTime, formatMoney, formatMonth, formatNumber, shortNumber } from '@/lib/format';
import { Button, ButtonLink } from '@/ui/button';
import { Card, PageTitle } from '@/ui/card';
import { ColumnChart, LineChart } from '@/ui/charts';
import { KpiGrid } from '@/ui/kpi';

type Figure = { group: string; label: string; unit: 'count' | 'cents'; from: string; href: string | null; isTotal: boolean; sum: 'add' | 'last' | 'middle'; values: number[]; total: number };
type Props = { months: string[]; count: number; figures: Figure[]; checks: { at: string; rows: { label: string; isRight: boolean; words: string; href: string | null }[] } };
const show = (one: Figure, value: number) => (one.unit === 'cents' ? formatMoney(one.sum === 'add' && Math.abs(value) >= 100000 ? Math.round(value / 100) * 100 : value) : formatNumber(value));
const together = { add: 'Together', last: 'Now', middle: 'Usual' };

export default function AdminReports({ months, count, figures, checks }: Props) {
    const groups = [...new Set(figures.map((one) => one.group))];
    const half = Math.floor(count / 2);
    const part = (values: number[]) => values.reduce((sum, value) => sum + value, 0);
    return (
        <>
            <Head title="Reports" />
            <PageTitle title="Reports" actions={<><ButtonLink href={`/admin/reports/table?months=${count}`} look="line" plain><Download size={18} aria-hidden />Table</ButtonLink><ButtonLink href={`/admin/reports/pdf?months=${count}`} look="line" plain><Download size={18} aria-hidden />PDF</ButtonLink></>}>Every number comes from the part that keeps it.</PageTitle>
            <div role="group" aria-label="Time" className="mb-4 flex flex-wrap gap-2">{[3, 6, 12, 24].map((one) => <button key={one} type="button" aria-pressed={count === one} onClick={() => router.get('/admin/reports', { months: one }, { preserveScroll: true, preserveState: true })} className={`min-h-11 rounded-pill border px-4 font-medium ${count === one ? 'border-action bg-action text-white' : 'border-line-strong bg-surface hover:bg-canvas'}`}>{one} months</button>)}</div>
            <KpiGrid items={figures.filter((one) => one.isTotal).map((one) => { const [old, now] = [part(one.values.slice(0, half)), part(one.values.slice(-half))]; return { label: one.label, value: one.unit === 'cents' ? `$${shortNumber(Math.round(one.total / 100))}` : shortNumber(one.total), note: one.sum !== 'add' || old <= 0 ? one.from : `${now >= old ? '+' : ''}${Math.round(((now - old) / old) * 100)}% on the ${half} months before`, tone: one.sum === 'add' && now > old ? 'good' as const : 'plain' as const, trend: one.values.slice(-12), href: one.href ?? undefined }; })} />
            <Card title="Is everything right?" note={formatDateTime(checks.at)}><ul className="grid gap-3 lg:grid-cols-3">{checks.rows.map((one) => <li key={one.label} className={`flex gap-3 rounded-card p-4 ${one.isRight ? 'bg-good-soft' : 'bg-bad-soft'}`}>{one.isRight ? <CircleCheck size={22} aria-hidden className="shrink-0 text-good" /> : <CircleAlert size={22} aria-hidden className="shrink-0 text-bad" />}<div className="min-w-0"><p className="font-semibold">{one.href ? <Link href={one.href} className="hover:underline">{one.label}</Link> : one.label}</p><p>{one.words}</p></div></li>)}</ul><Button look="line" className="mt-4" onClick={() => router.post('/admin/reports/again', {}, { preserveScroll: true })}>Check again</Button></Card>
            <div className="mt-4 grid gap-4 lg:mt-5 lg:gap-5">{groups.map((group) => <Group key={group} name={group} months={months} figures={figures.filter((one) => one.group === group)} />)}</div>
        </>
    );
}

function Group({ name, months, figures }: { name: string; months: string[]; figures: Figure[] }) {
    const start = Math.max(0, figures.findIndex((one) => one.isTotal));
    const [at, setAt] = useState(start);
    const now = figures[at];
    if (!now) return null;
    const values = now.unit === 'cents' ? now.values.map((one) => Math.round(one / 100)) : now.values;
    const labels = months.map((one, index) => `${formatMonth(one)}${index === 0 || one.endsWith('-01') ? ` ${one.slice(2, 4)}` : ''}`);
    return (
        <Card title={name}><div className="grid gap-6 lg:grid-cols-[1fr_1.5fr] lg:items-start">
            <ul className="overflow-hidden rounded-card border border-line">{figures.map((one, index) => <li key={one.label} className="border-t border-line first:border-0"><button type="button" aria-pressed={index === at} onClick={() => setAt(index)} className={`flex min-h-12 w-full items-center justify-between gap-3 px-4 py-2 text-left ${index === at ? 'bg-action-soft font-semibold text-action-dark' : 'hover:bg-canvas'}`}><span className="min-w-0">{one.label}</span><span className="shrink-0 text-right">{show(one, one.total)}<span className="block text-xs font-normal text-ink-soft">{together[one.sum]}</span></span></button></li>)}</ul>
            <div className="min-w-0">{now.sum === 'add' && now.values.every((one) => one >= 0) ? <ColumnChart title={`${now.label}${now.unit === 'cents' ? ', $' : ''}`} name={now.label} labels={labels} values={values} /> : <LineChart title={`${now.label}${now.unit === 'cents' ? ', $' : ''}`} labels={labels} series={[{ name: now.label, values }]} />}<p className="mt-2 text-sm text-ink-soft">From: {now.from}. {now.href && <Link href={now.href} className="font-medium text-action-dark underline">See the records</Link>}</p></div>
        </div></Card>
    );
}
